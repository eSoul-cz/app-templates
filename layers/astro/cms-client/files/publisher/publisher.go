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
	// The end of the build log that goes into a failed publish's message (the CMS keeps 2000 characters).
	messageTail = 1500
)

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
	release     string
	message     string
	contentHash string
}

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

	mu          sync.Mutex
	publishes   map[int]*record
	lastRelease string

	reports sync.WaitGroup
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
	}
	if err := json.Unmarshal(data, &saved); err != nil {
		return fmt.Errorf("%s: %w", p.cfg.stateFile, err)
	}
	p.mu.Lock()
	defer p.mu.Unlock()
	p.lastRelease = saved.LastRelease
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

// save writes the state atomically. The caller holds p.mu.
func (p *publisher) save() {
	data, err := json.Marshal(map[string]any{"publishes": p.publishes, "lastRelease": p.lastRelease})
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

// enqueue queues a publish and returns its state. A publish that is queued or running already stays as it is.
func (p *publisher) enqueue(id int, trigger string) string {
	p.mu.Lock()
	if r, ok := p.publishes[id]; ok && (r.State == stateQueued || r.State == stateRunning) {
		p.mu.Unlock()
		return r.State
	}
	p.publishes[id] = &record{State: stateQueued, Trigger: trigger, Updated: p.now().UTC()}
	p.prune()
	p.save()
	p.mu.Unlock()

	select {
	case p.wake <- struct{}{}:
	default:
	}
	return stateQueued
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

// run builds one batch at a time until ctx ends. Publishes that arrive during a build wait for the next one.
func (p *publisher) run(ctx context.Context) {
	start := p.cfg.buildOnStart
	for ctx.Err() == nil {
		if batch := p.takeBatch(); len(batch) > 0 {
			// Publishes cut off by a restart are built first; that build also serves as the build at start.
			start = false
			p.buildBatch(ctx, batch)
			continue
		}
		if start {
			start = false
			p.buildAtStart(ctx)
			continue
		}
		select {
		case <-ctx.Done():
		case <-p.wake:
		}
	}
}

func (p *publisher) buildBatch(ctx context.Context, batch []int) {
	out := p.build(ctx, batch, "publish")
	p.mu.Lock()
	defer p.mu.Unlock()
	if out.interrupted {
		for _, id := range batch {
			p.publishes[id].State = stateQueued
		}
		p.save()
		return
	}

	message := out.message
	if len(batch) > 1 {
		message += fmt.Sprintf(" Built together with publishes %v.", batch)
	}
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

	p.reports.Go(func() {
		for _, id := range batch {
			p.report(ctx, fmt.Sprintf("/cms-api/v1/publishes/%d/status", id), callbackBody(out, message, ""))
		}
	})
}

// buildAtStart builds the current content when the publisher starts: this is how a code deploy reaches the site. The CMS
// records it in its history (trigger `start`).
func (p *publisher) buildAtStart(ctx context.Context) {
	out := p.build(ctx, nil, "start")
	if out.interrupted {
		return
	}
	p.reports.Go(func() {
		p.report(ctx, "/cms-api/v1/publishes", callbackBody(out, out.message, "start"))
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

// build runs scripts/publish-build.sh in a process group of its own. A failed step leaves `current` as it is.
func (p *publisher) build(ctx context.Context, batch []int, kind string) outcome {
	release := p.nextRelease(ctx)
	if ctx.Err() != nil {
		return outcome{interrupted: true}
	}
	buildCtx, cancel := context.WithTimeout(ctx, p.cfg.timeout)
	defer cancel()

	cmd := exec.CommandContext(buildCtx, "sh", p.cfg.buildScript, release)
	cmd.Dir = p.cfg.workDir
	cmd.Env = p.buildEnv(release)
	cmd.SysProcAttr = &syscall.SysProcAttr{Setpgid: true}
	cmd.Cancel = func() error { return syscall.Kill(-cmd.Process.Pid, syscall.SIGKILL) }
	cmd.WaitDelay = 5 * time.Second
	output := &tailBuffer{limit: 16 << 10}
	cmd.Stdout, cmd.Stderr = output, output

	started := p.now()
	p.log.Info("build started", "kind", kind, "release", release, "publishes", batch)
	err := cmd.Run()
	took := p.now().Sub(started).Milliseconds()

	switch {
	case ctx.Err() != nil:
		p.log.Warn("build interrupted by shutdown; it runs again after the restart", "release", release, "publishes", batch)
		return outcome{interrupted: true}
	case err == nil:
		hash, hashErr := readContentHash(p.cfg.sourceInfo)
		if hashErr != nil {
			p.log.Warn("the content hash of the build is unknown", "error", hashErr.Error())
		}
		p.log.Info("build finished", "kind", kind, "release", release, "publishes", batch, "ms", took, "result", "success", "contentHash", hash)
		return outcome{ok: true, release: release, message: "Release " + release + ".", contentHash: hash}
	}

	reason := fmt.Sprintf("The build failed (%v)", err)
	if errors.Is(buildCtx.Err(), context.DeadlineExceeded) {
		reason = fmt.Sprintf("The build took longer than %s and was stopped", p.cfg.timeout)
	}
	log := output.String()
	p.log.Error("build failed", "kind", kind, "release", release, "publishes", batch, "ms", took, "reason", reason, "output", lastRunes(log, 8000))
	return outcome{message: fmt.Sprintf("%s. The previous release stays live.\n%s", reason, lastRunes(log, messageTail))}
}

// buildEnv is the publisher's environment without its own secrets: the build runs third-party code and needs only the
// export token. CMS_API_URL points to the gateway.
func (p *publisher) buildEnv(release string) []string {
	env := []string{}
	for _, entry := range os.Environ() {
		name, _, _ := strings.Cut(entry, "=")
		switch name {
		case "PUBLISHER_TOKEN", "CMS_CALLBACK_TOKEN", "CMS_API_URL", "CMS_SOURCE", "PUBLISHER_RELEASE":
			continue
		}
		env = append(env, entry)
	}
	return append(env, "CMS_SOURCE=api", "CMS_API_URL="+p.cfg.cmsAPIURL(), "PUBLISHER_RELEASE="+release)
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
	return string(runes[max(0, len(runes)-n):])
}
