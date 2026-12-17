package main

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"log/slog"
	"maps"
	"net/http"
	"os"
	"os/exec"
	"path/filepath"
	"slices"
	"strings"
	"sync"
	"syscall"
	"time"
)

const (
	stateQueued  = "queued"
	stateRunning = "running"
	stateSuccess = "success"
	stateFailed  = "failed"

	// Finished publishes kept for GET /publishes/{id}; the oldest go first.
	keptPublishes = 200
	// The longest message of a result, the end of the build log included (the CMS keeps 2000 characters).
	maxMessage = 2000
	// Publishes named one by one in the message of a batch; a larger batch is summarised.
	namedPublishes = 20
)

// errFinished refuses a publish that was built already: a new attempt is a new publish of the CMS, so a late report of the
// earlier build can never overwrite the result of a later one.
var errFinished = errors.New("the publish is finished")

type record struct {
	State       string    `json:"state"`
	Trigger     string    `json:"trigger,omitempty"`
	Release     string    `json:"release,omitempty"`
	Message     string    `json:"message,omitempty"`
	ContentHash string    `json:"contentHash,omitempty"`
	Updated     time.Time `json:"updated"`
}

// outcome is the result of one build.
type outcome struct {
	ok          bool
	interrupted bool // the publisher was stopped during the build: it is built again after the restart
	skipped     bool // a nightly build found the site rolled back and built nothing
	release     string
	message     string // "Release <id>." or the reason of the failure
	log         string // the end of the build log of a failure
	contentHash string
}

// message is the result of a build as the CMS gets it: the outcome, the publishes built together and, for a failure, as much of
// the end of the build log as fits in maxMessage.
func (out outcome) messageFor(batch []int) string {
	message := out.message
	switch {
	case len(batch) > namedPublishes:
		message += fmt.Sprintf(" Built together with %d publishes (%d to %d).", len(batch), batch[0], batch[len(batch)-1])
	case len(batch) > 1:
		message += fmt.Sprintf(" Built together with publishes %v.", batch)
	}
	if out.log != "" {
		message += "\n" + lastRunes(out.log, maxMessage-len([]rune(message))-1)
	}
	return message
}

// liveRelease is the release the last successful build installed, or the one a rollback switched to.
type liveRelease struct {
	Release     string `json:"release"`
	ContentHash string `json:"contentHash"`
	// Built incrementally (not forced): the weekly comparison has something to compare.
	Incremental bool `json:"incremental"`
	// The site was rolled back (POST /rollbacks, or by a person on the server): the nightly build, the comparison and a restart of
	// the same container wait for the next publish, which builds the current content again. Otherwise they would undo the rollback.
	RolledBack bool `json:"rolledBack,omitempty"`
	// The container that installed the release or found the site rolled back (its hostname, the container's id). A restart of that
	// container (a crash, a host reboot) keeps a rollback; a deploy creates a new container, which builds at start and so ends it.
	Container string `json:"container,omitempty"`
}

// The exit codes of `publish-build.sh` besides 0 and 1: the comparison found a difference (10) or new content since the live
// release (11); the site serves another release than PUBLISHER_EXPECT_CURRENT, so it was rolled back (12); a rollback names
// no release of the site (13).
const (
	compareDiffers = 10
	compareStale   = 11
	exitRolledBack = 12
	exitNoRelease  = 13
)

type cmsClient interface {
	do(ctx context.Context, method, uri string, header http.Header, body []byte) (*fcgiResponse, error)
}

type publisher struct {
	cfg  config
	cms  cmsClient
	log  *slog.Logger
	now  func() time.Time
	wake chan struct{}

	// Pauses between the attempts of a callback.
	retryDelays []time.Duration

	// work is held while the publisher builds or compares: a rollback runs only when it can take it.
	work sync.Mutex

	mu          sync.Mutex
	publishes   map[int]*record
	lastRelease string
	// The live release; with incremental builds (cfg.incremental) also when the next forced build and comparison are due.
	live        liveRelease
	compared    string // the last release the comparison judged
	nextForce   time.Time
	nextCompare time.Time
	startDue    bool // the build at start has not run yet

	reports  sync.WaitGroup
	children children
}

func newPublisher(cfg config, cms cmsClient, log *slog.Logger) *publisher {
	return &publisher{
		cfg:         cfg,
		cms:         cms,
		log:         log,
		now:         time.Now,
		wake:        make(chan struct{}, 1),
		retryDelays: []time.Duration{time.Second, 4 * time.Second, 9 * time.Second, 16 * time.Second},
		publishes:   map[int]*record{},
	}
}

// restore reads the state file. A publish that was running when the publisher stopped is queued again, so it is built
// instead of reported as failed.
func (p *publisher) restore() error {
	data, err := os.ReadFile(p.cfg.stateFile)
	if errors.Is(err, os.ErrNotExist) {
		return nil
	}
	if err != nil {
		return err
	}
	var saved struct {
		Publishes   map[int]*record `json:"publishes"`
		LastRelease string          `json:"lastRelease"`
		Live        liveRelease     `json:"live"`
		NextForce   time.Time       `json:"nextForce"`
		NextCompare time.Time       `json:"nextCompare"`
		Compared    string          `json:"compared"`
	}
	if err := json.Unmarshal(data, &saved); err != nil {
		return fmt.Errorf("%s: %w", p.cfg.stateFile, err)
	}
	p.mu.Lock()
	defer p.mu.Unlock()
	p.lastRelease = saved.LastRelease
	p.live, p.nextForce, p.nextCompare, p.compared = saved.Live, saved.NextForce, saved.NextCompare, saved.Compared
	for id, r := range saved.Publishes {
		if r == nil || id < 1 {
			continue
		}
		if r.State == stateRunning {
			r.State = stateQueued
		}
		p.publishes[id] = r
	}
	return nil
}

// save writes the state atomically and logs a failure. The caller holds p.mu.
func (p *publisher) save() error {
	data, err := json.Marshal(map[string]any{
		"publishes": p.publishes, "lastRelease": p.lastRelease, "live": p.live, "nextForce": p.nextForce, "nextCompare": p.nextCompare,
		"compared": p.compared,
	})
	if err == nil {
		err = os.MkdirAll(filepath.Dir(p.cfg.stateFile), 0o700)
	}
	if err == nil {
		tmp := p.cfg.stateFile + ".tmp"
		if err = os.WriteFile(tmp, data, 0o600); err == nil {
			err = os.Rename(tmp, p.cfg.stateFile)
		}
	}
	if err != nil {
		p.log.Error("cannot save the state", "error", err.Error())
	}
	return err
}

// prune drops the oldest finished publishes beyond keptPublishes. The caller holds p.mu.
func (p *publisher) prune() {
	finished := []int{}
	for id, r := range p.publishes {
		if r.State == stateSuccess || r.State == stateFailed {
			finished = append(finished, id)
		}
	}
	slices.Sort(finished)
	for _, id := range finished[:max(0, len(finished)-keptPublishes)] {
		delete(p.publishes, id)
	}
}

// enqueue queues a publish and returns its state. A publish that is queued or running already stays as it is, a finished one
// is refused (errFinished). A publish is accepted only once the state file holds it, so a restart cannot lose it.
func (p *publisher) enqueue(id int, trigger string) (string, error) {
	p.mu.Lock()
	if r, ok := p.publishes[id]; ok {
		state := r.State
		p.mu.Unlock()
		if state == stateSuccess || state == stateFailed {
			return state, errFinished
		}
		return state, nil
	}
	p.publishes[id] = &record{State: stateQueued, Trigger: trigger, Updated: p.now().UTC()}
	p.prune()
	if err := p.save(); err != nil {
		delete(p.publishes, id)
		p.mu.Unlock()
		return "", err
	}
	p.mu.Unlock()

	select {
	case p.wake <- struct{}{}:
	default:
	}
	return stateQueued, nil
}

func (p *publisher) lookup(id int) (record, bool) {
	p.mu.Lock()
	defer p.mu.Unlock()
	r, ok := p.publishes[id]
	if !ok {
		return record{}, false
	}
	return *r, true
}

// takeBatch marks every queued publish as running and returns their ids: one build serves them all.
func (p *publisher) takeBatch() []int {
	p.mu.Lock()
	defer p.mu.Unlock()
	batch := []int{}
	for _, id := range slices.Sorted(maps.Keys(p.publishes)) {
		if r := p.publishes[id]; r.State == stateQueued {
			r.State = stateRunning
			r.Updated = p.now().UTC()
			batch = append(batch, id)
		}
	}
	if len(batch) > 0 {
		p.save()
	}
	return batch
}

// run builds one batch at a time until ctx ends. Publishes that arrive during a build wait for the next one. With
// incremental builds the first build renders everything (a code deploy may change what every page renders), unless the same
// image restarted on a rolled back site, and when idle the publisher runs the guards that are due (guard).
func (p *publisher) run(ctx context.Context) {
	force := p.cfg.incremental
	p.mu.Lock()
	p.startDue = p.cfg.buildOnStart
	if p.startDue && p.live.RolledBack && p.sameContainer() {
		p.startDue, force = false, false
		p.log.Info("the site was rolled back; a restart of the same container keeps it until the next publish or deploy", "release", p.live.Release)
	}
	if p.nextCompare.IsZero() {
		p.nextCompare = p.now().Add(p.cfg.compareInterval)
	}
	p.mu.Unlock()
	for ctx.Err() == nil {
		if p.step(ctx, &force) {
			continue
		}
		select {
		case <-ctx.Done():
		case <-p.wake:
		case <-p.guardTimer():
		}
	}
}

// step does the next work there is, holding p.work so that no rollback runs during it, and reports whether there was any.
func (p *publisher) step(ctx context.Context, force *bool) bool {
	p.work.Lock()
	defer p.work.Unlock()
	if batch := p.takeBatch(); len(batch) > 0 {
		// Publishes cut off by a restart are built first; that build also serves as the build at start.
		p.takeStart()
		p.buildBatch(ctx, batch, *force)
		*force = false
		return true
	}
	if p.takeStart() {
		p.buildAtStart(ctx, *force)
		*force = false
		return true
	}
	return p.guard(ctx)
}

// takeStart reports whether the build at start is due, and marks it done.
func (p *publisher) takeStart() bool {
	p.mu.Lock()
	defer p.mu.Unlock()
	due := p.startDue
	p.startDue = false
	return due
}

func (p *publisher) buildBatch(ctx context.Context, batch []int, force bool) {
	out := p.build(ctx, batch, "publish", force)
	p.mu.Lock()
	defer p.mu.Unlock()
	if out.interrupted {
		for _, id := range batch {
			p.publishes[id].State = stateQueued
		}
		p.save()
		return
	}

	message := out.messageFor(batch)
	state := stateFailed
	if out.ok {
		state = stateSuccess
	}
	for _, id := range batch {
		r := p.publishes[id]
		r.State, r.Message, r.ContentHash, r.Updated = state, message, out.contentHash, p.now().UTC()
		if out.ok {
			r.Release = out.release
		}
	}
	p.prune()
	p.save()

	// The reports outlive a stop (SIGTERM cancels ctx): main waits for them until its shutdown deadline.
	reportCtx := context.WithoutCancel(ctx)
	p.reports.Go(func() {
		for _, id := range batch {
			p.report(reportCtx, fmt.Sprintf("/cms-api/v1/publishes/%d/status", id), callbackBody(out, message, ""))
		}
	})
}

// buildAtStart builds the current content when the publisher starts: this is how a code deploy reaches the site. The CMS
// records it in its history (trigger `start`).
func (p *publisher) buildAtStart(ctx context.Context, force bool) {
	out := p.build(ctx, nil, "start", force)
	if out.interrupted || out.skipped {
		return
	}
	reportCtx := context.WithoutCancel(ctx)
	p.reports.Go(func() {
		p.report(reportCtx, "/cms-api/v1/publishes", callbackBody(out, out.messageFor(nil), "start"))
	})
}

func callbackBody(out outcome, message, trigger string) map[string]any {
	body := map[string]any{"result": "FAILURE", "message": message, "contentHash": nil, "release": nil}
	if out.ok {
		body["result"], body["contentHash"], body["release"] = "SUCCESS", nilIfEmpty(out.contentHash), out.release
	}
	if trigger != "" {
		body["trigger"] = trigger
	}
	return body
}

func nilIfEmpty(value string) any {
	if value == "" {
		return nil
	}
	return value
}

// report sends a result to the CMS. Transport errors, 5xx and 429 are retried; another answer ends it.
func (p *publisher) report(ctx context.Context, uri string, body map[string]any) {
	payload, _ := json.Marshal(body)
	header := http.Header{
		"Content-Type":  {"application/json"},
		"Accept":        {"application/json"},
		"Authorization": {"Bearer " + p.cfg.callbackToken},
	}
	for attempt := 0; ; attempt++ {
		response, err := p.cms.do(ctx, http.MethodPost, uri, header, payload)
		switch {
		case err == nil && response.status < 300:
			p.log.Info("reported to the CMS", "uri", uri, "result", body["result"])
			return
		case err == nil && response.status != http.StatusTooManyRequests && response.status < 500:
			p.log.Warn("the CMS refused the report", "uri", uri, "status", response.status)
			return
		}
		failure := []any{"uri", uri, "attempt", attempt + 1}
		if err != nil {
			failure = append(failure, "error", err.Error())
		} else {
			failure = append(failure, "status", response.status)
		}
		if attempt >= len(p.retryDelays) {
			p.log.Error("the report did not reach the CMS; Refresh status in the CMS asks the publisher", failure...)
			return
		}
		p.log.Warn("the report did not reach the CMS, retrying", failure...)
		select {
		case <-ctx.Done():
			return
		case <-time.After(p.retryDelays[attempt]):
		}
	}
}

// nextRelease names the release after the image's commit (`r<UTC time>-<commit>`). Two builds within one second, also
// across a restart, wait for the next one: an existing release is never replaced.
func (p *publisher) nextRelease(ctx context.Context) string {
	for {
		now := p.now().UTC()
		id := "r" + now.Format("20060102150405") + "-" + p.cfg.commit
		p.mu.Lock()
		fresh := id != p.lastRelease
		if fresh {
			p.lastRelease = id
			p.save()
		}
		p.mu.Unlock()
		if fresh {
			return id
		}
		select {
		case <-ctx.Done():
			return id
		case <-time.After(now.Truncate(time.Second).Add(time.Second).Sub(now)):
		}
	}
}

// build runs scripts/publish-build.sh for a new release. A failed step leaves `current` as it is.
func (p *publisher) build(ctx context.Context, batch []int, kind string, force bool) outcome {
	release := p.nextRelease(ctx)
	if ctx.Err() != nil {
		return outcome{interrupted: true}
	}
	env := []string{"PUBLISHER_RELEASE=" + release}
	if force {
		env = append(env, "PUBLISHER_FORCE=1")
	}
	// A publish always builds. The nightly build, and the build at start of the container that installed the live release (a
	// restart), only renew the release the publisher installed: a site rolled back by a person on the server stays as it is.
	if kind == "nightly" || kind == "start" {
		p.mu.Lock()
		if kind == "nightly" || p.sameContainer() {
			env = append(env, p.expectCurrent()...)
		}
		p.mu.Unlock()
	}
	p.log.Info("build started", "kind", kind, "release", release, "publishes", batch, "force", force)
	result := p.runScript(ctx, []string{release}, env)

	switch {
	case result.interrupted:
		p.log.Warn("build interrupted by shutdown; it runs again after the restart", "release", release, "publishes", batch)
		return outcome{interrupted: true}
	case result.exitCode == exitRolledBack:
		p.rolledBack(kind, result.output)
		return outcome{skipped: true}
	case result.err == nil:
		hash, hashErr := readContentHash(p.cfg.sourceInfo)
		if hashErr != nil {
			p.log.Warn("the content hash of the build is unknown", "error", hashErr.Error())
		}
		p.log.Info("build finished", "kind", kind, "release", release, "publishes", batch, "ms", result.ms, "result", "success", "contentHash", hash)
		p.mu.Lock()
		p.live = liveRelease{Release: release, ContentHash: hash, Incremental: p.cfg.incremental && !force, Container: p.cfg.container}
		if force {
			p.nextForce = p.now().Add(p.cfg.forceInterval)
		}
		p.save()
		p.mu.Unlock()
		return outcome{ok: true, release: release, message: "Release " + release + ".", contentHash: hash}
	}

	reason := fmt.Sprintf("The build failed (%v)", result.err)
	if result.timedOut {
		reason = fmt.Sprintf("The build took longer than %s and was stopped", p.cfg.timeout)
	}
	p.log.Error("build failed", "kind", kind, "release", release, "publishes", batch, "ms", result.ms, "reason", reason, "output", lastRunes(result.output, 8000))
	return outcome{message: reason + ". The previous release stays live.", log: lastRunes(result.output, maxMessage)}
}

// scriptRun is the result of one run of scripts/publish-build.sh.
type scriptRun struct {
	err         error
	exitCode    int
	output      string
	ms          int64
	timedOut    bool
	interrupted bool // the publisher is stopping
}

// runScript runs scripts/publish-build.sh in a process group of its own, which it kills as a whole at the build timeout.
func (p *publisher) runScript(ctx context.Context, args, env []string) scriptRun {
	buildCtx, cancel := context.WithTimeout(ctx, p.cfg.timeout)
	defer cancel()

	cmd := exec.CommandContext(buildCtx, "sh", append([]string{p.cfg.buildScript}, args...)...)
	cmd.Dir = p.cfg.workDir
	cmd.Env = append(p.buildEnv(), env...)
	cmd.SysProcAttr = &syscall.SysProcAttr{Setpgid: true}
	cmd.Cancel = func() error { return syscall.Kill(-cmd.Process.Pid, syscall.SIGKILL) }
	cmd.WaitDelay = 5 * time.Second
	output := &tailBuffer{limit: 16 << 10}
	cmd.Stdout, cmd.Stderr = output, output

	started := p.now()
	p.children.buildStarted()
	err := cmd.Run()
	p.children.buildEnded()

	result := scriptRun{err: err, output: output.String(), ms: p.now().Sub(started).Milliseconds(), interrupted: ctx.Err() != nil}
	result.timedOut = !result.interrupted && errors.Is(buildCtx.Err(), context.DeadlineExceeded)
	var exit *exec.ExitError
	if errors.As(err, &exit) {
		result.exitCode = exit.ExitCode()
	}
	return result
}

// guard runs the guard of incremental builds that is due, when the publisher is idle (ADR-0010, Decision 10): a forced build
// every PUBLISHER_FORCE_INTERVAL (nightly), and at most every PUBLISHER_COMPARE_INTERVAL (weekly) a comparison of the live
// release, when it was built incrementally and not compared yet, with a forced build of the same content. It reports whether
// it ran one.
func (p *publisher) guard(ctx context.Context) bool {
	if !p.cfg.incremental {
		return false
	}
	p.mu.Lock()
	now := p.now()
	forceDue := !p.live.RolledBack && !now.Before(p.nextForce)
	compareDue := p.comparable() && !now.Before(p.nextCompare)
	live := p.live
	p.mu.Unlock()

	switch {
	case forceDue:
		if out := p.build(ctx, nil, "nightly", true); !out.ok && !out.interrupted && !out.skipped {
			p.later(&p.nextForce, time.Hour)
		}
	case compareDue:
		p.compare(ctx, live)
	default:
		return false
	}
	return true
}

// comparable reports whether the live release was built incrementally, is still live and was not judged yet. The caller
// holds p.mu.
func (p *publisher) comparable() bool {
	return p.live.Incremental && !p.live.RolledBack && p.live.Release != p.compared
}

// guardTimer fires when the next guard is due; nil without incremental builds or while none is due (a rolled back site).
func (p *publisher) guardTimer() <-chan time.Time {
	if !p.cfg.incremental {
		return nil
	}
	p.mu.Lock()
	defer p.mu.Unlock()
	var next time.Time
	due := !p.live.RolledBack
	if due {
		next = p.nextForce
	}
	if p.comparable() && (!due || p.nextCompare.Before(next)) {
		next, due = p.nextCompare, true
	}
	if !due {
		return nil
	}
	return time.After(max(next.Sub(p.now()), 0))
}

// expectCurrent is the environment that makes a nightly build, a build at start or a comparison check that the site still serves
// the release the publisher installed (exitRolledBack otherwise). The caller holds p.mu.
func (p *publisher) expectCurrent() []string {
	if p.live.Release == "" {
		return nil
	}
	return []string{"PUBLISHER_EXPECT_CURRENT=" + p.live.Release}
}

// sameContainer reports whether this container installed the live release or found the site rolled back: the publisher was
// restarted, not deployed. The caller holds p.mu.
func (p *publisher) sameContainer() bool {
	return p.cfg.container != "" && p.live.Container == p.cfg.container
}

// rolledBack records that the site serves another release than the publisher installed: a person rolled it back on the
// server. The nightly build, the comparison and a restart of this container wait for the next publish.
func (p *publisher) rolledBack(run string, output string) {
	p.log.Info("the site was rolled back; the nightly build and the comparison wait for the next publish", "run", run, "output", lastRunes(output, 500))
	p.mu.Lock()
	p.live.RolledBack, p.live.Container = true, p.cfg.container
	p.save()
	p.mu.Unlock()
}

// compare builds the content of the live release in full and compares it with that release. A difference means a cache key
// missed something: it is logged as an error (Grafana alerts on it) and the next build is forced, which repairs the site.
func (p *publisher) compare(ctx context.Context, live liveRelease) {
	p.mu.Lock()
	env := append([]string{"PUBLISHER_COMPARE_HASH=" + live.ContentHash}, p.expectCurrent()...)
	p.mu.Unlock()
	result := p.runScript(ctx, []string{"--compare"}, env)
	next := p.cfg.compareInterval
	switch {
	case result.interrupted:
		return
	case result.err == nil:
		p.log.Info("the incremental release is identical to a forced build", "release", live.Release, "ms", result.ms)
		p.judged(live.Release)
	case result.exitCode == compareDiffers:
		p.log.Error("the incremental release differs from a forced build", "release", live.Release, "output", lastRunes(result.output, 8000))
		p.judged(live.Release)
		p.later(&p.nextForce, 0)
	case result.exitCode == exitRolledBack:
		p.rolledBack("comparison", result.output)
		return
	case result.exitCode == compareStale:
		p.log.Info("the content changed since the live release; the comparison runs again later", "release", live.Release)
		next = time.Hour
	default:
		p.log.Warn("the comparison build failed; it runs again later", "release", live.Release, "error", result.err.Error(), "output", lastRunes(result.output, 8000))
		next = time.Hour
	}
	p.later(&p.nextCompare, next)
}

func (p *publisher) judged(release string) {
	p.mu.Lock()
	p.compared = release
	p.mu.Unlock()
}

// later sets a due time of a guard to now + after, and saves it.
func (p *publisher) later(due *time.Time, after time.Duration) {
	p.mu.Lock()
	*due = p.now().Add(after)
	p.save()
	p.mu.Unlock()
}

// buildEnv is the publisher's environment without its own secrets: the build runs third-party code and needs only the
// export token. CMS_API_URL points to the gateway. The caller adds what the run needs (PUBLISHER_RELEASE, PUBLISHER_FORCE,
// PUBLISHER_COMPARE_HASH, PUBLISHER_EXPECT_CURRENT).
func (p *publisher) buildEnv() []string {
	env := []string{}
	for _, entry := range os.Environ() {
		name, _, _ := strings.Cut(entry, "=")
		switch name {
		case "PUBLISHER_TOKEN", "CMS_CALLBACK_TOKEN", "CMS_API_URL", "CMS_SOURCE", "PUBLISHER_RELEASE", "PUBLISHER_FORCE", "PUBLISHER_COMPARE_HASH", "PUBLISHER_EXPECT_CURRENT", "NO_COLOR", "FORCE_COLOR":
			continue
		}
		env = append(env, entry)
	}
	// No colours: the end of the log goes to the CMS as plain text.
	return append(env, "CMS_SOURCE=api", "CMS_API_URL="+p.cfg.cmsAPIURL(), "NO_COLOR=1", "FORCE_COLOR=0")
}

// readContentHash reads export.contentHash of the export the build was made from.
func readContentHash(path string) (string, error) {
	data, err := os.ReadFile(path)
	if err != nil {
		return "", err
	}
	var info struct {
		Export struct {
			ContentHash string `json:"contentHash"`
		} `json:"export"`
	}
	if err := json.Unmarshal(data, &info); err != nil {
		return "", fmt.Errorf("%s: %w", path, err)
	}
	return info.Export.ContentHash, nil
}

// tailBuffer keeps the last `limit` bytes written to it.
type tailBuffer struct {
	mu    sync.Mutex
	limit int
	data  []byte
}

func (t *tailBuffer) Write(b []byte) (int, error) {
	t.mu.Lock()
	defer t.mu.Unlock()
	t.data = append(t.data, b...)
	if over := len(t.data) - t.limit; over > 0 {
		t.data = append(t.data[:0], t.data[over:]...)
	}
	return len(b), nil
}

func (t *tailBuffer) String() string {
	t.mu.Lock()
	defer t.mu.Unlock()
	return strings.ToValidUTF8(string(t.data), "")
}

func lastRunes(s string, n int) string {
	runes := []rune(strings.TrimSpace(s))
	return string(runes[min(len(runes), max(0, len(runes)-n)):])
}
