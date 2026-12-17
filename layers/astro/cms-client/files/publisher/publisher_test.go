package main

import (
	"context"
	"errors"
	"os"
	"path/filepath"
	"regexp"
	"strconv"
	"strings"
	"syscall"
	"testing"
	"time"
)

var releasePattern = regexp.MustCompile(`^r\d{14}-abc1234$`)

func TestAPublishBuildsAndReportsTheReleaseAndTheContentHash(t *testing.T) {
	t.Setenv("PUBLISHER_TOKEN", "must-not-reach-the-build")
	t.Setenv("CMS_CALLBACK_TOKEN", "must-not-reach-the-build")
	t.Setenv("CMS_API_TOKEN", "export-token")
	p, cms := newTestPublisher(t, `
printf '%s' "$1" > release.txt
env > env.txt
printf '{"source":"api","export":{"contentHash":"sha256:feed"}}' > source.json
`)
	start(t, p)

	p.enqueue(1, "manual")
	callback := cms.waitFor(t, "/cms-api/v1/publishes/1/status")

	release := readFile(t, filepath.Join(p.cfg.workDir, "release.txt"))
	if !releasePattern.MatchString(release) {
		t.Fatalf("release id %q does not name the commit", release)
	}
	want := map[string]any{"result": "SUCCESS", "release": release, "contentHash": "sha256:feed", "message": "Release " + release + "."}
	for key, value := range want {
		if callback.Body[key] != value {
			t.Errorf("callback %s = %v, want %v", key, callback.Body[key], value)
		}
	}
	if callback.Method != "POST" || callback.Authorization != "Bearer callback-token" {
		t.Errorf("callback %s with %q", callback.Method, callback.Authorization)
	}
	if state := p.stateOf(1); state != stateSuccess {
		t.Errorf("state %q", state)
	}

	env := readFile(t, filepath.Join(p.cfg.workDir, "env.txt"))
	for _, line := range []string{"CMS_API_URL=http://127.0.0.1:8788/cms-api/v1", "CMS_SOURCE=api", "CMS_API_TOKEN=export-token", "PUBLISHER_RELEASE=" + release} {
		if !strings.Contains(env, line+"\n") {
			t.Errorf("the build's environment misses %s", line)
		}
	}
	if strings.Contains(env, "must-not-reach-the-build") {
		t.Error("the build sees the publisher's own tokens")
	}
}

func TestAFailedBuildReportsTheEndOfItsLog(t *testing.T) {
	p, cms := newTestPublisher(t, `
echo "step one is fine"
echo "verify-dist: page /about/ has no title" >&2
exit 3
`)
	start(t, p)

	p.enqueue(7, "auto")
	callback := cms.waitFor(t, "/cms-api/v1/publishes/7/status")

	if callback.Body["result"] != "FAILURE" || callback.Body["release"] != nil || callback.Body["contentHash"] != nil {
		t.Fatalf("callback %v", callback.Body)
	}
	message, _ := callback.Body["message"].(string)
	for _, part := range []string{"The build failed (exit status 3)", "The previous release stays live.", "verify-dist: page /about/ has no title"} {
		if !strings.Contains(message, part) {
			t.Errorf("message %q misses %q", message, part)
		}
	}
	if state := p.stateOf(7); state != stateFailed {
		t.Errorf("state %q", state)
	}
}

func TestPublishesThatArriveDuringABuildShareTheNextBuild(t *testing.T) {
	p, cms := newTestPublisher(t, `
echo "$1" >> builds.txt
while [ ! -e go ]; do sleep 0.02; done
`)
	start(t, p)

	p.enqueue(1, "manual")
	eventually(t, "the first build", func() bool { return p.stateOf(1) == stateRunning })
	p.enqueue(2, "auto")
	p.enqueue(3, "auto")
	if state, err := p.enqueue(2, "auto"); state != stateQueued || err != nil {
		t.Errorf("a publish posted twice is %q (%v)", state, err)
	}
	if err := os.WriteFile(filepath.Join(p.cfg.workDir, "go"), nil, 0o600); err != nil {
		t.Fatal(err)
	}

	for id := 1; id <= 3; id++ {
		callback := cms.waitFor(t, "/cms-api/v1/publishes/"+strconv.Itoa(id)+"/status")
		if callback.Body["result"] != "SUCCESS" {
			t.Errorf("publish %d: %v", id, callback.Body)
		}
	}
	builds := strings.Fields(readFile(t, filepath.Join(p.cfg.workDir, "builds.txt")))
	if len(builds) != 2 {
		t.Fatalf("builds %v, want two", builds)
	}
	callback := cms.waitFor(t, "/cms-api/v1/publishes/3/status")
	if message := callback.Body["message"]; message != "Release "+builds[1]+". Built together with publishes [2 3]." {
		t.Errorf("message %q", message)
	}
}

func TestABuildOverTheTimeoutIsKilledWithItsChildren(t *testing.T) {
	p, cms := newTestPublisher(t, `
sleep 30 &
echo $! > child.pid
wait
`)
	p.cfg.timeout = 300 * time.Millisecond
	start(t, p)

	p.enqueue(1, "manual")
	callback := cms.waitFor(t, "/cms-api/v1/publishes/1/status")

	if message, _ := callback.Body["message"].(string); callback.Body["result"] != "FAILURE" || !strings.HasPrefix(message, "The build took longer than 300ms and was stopped. The previous release stays live.") {
		t.Errorf("callback %v", callback.Body)
	}
	pid, err := strconv.Atoi(strings.TrimSpace(readFile(t, filepath.Join(p.cfg.workDir, "child.pid"))))
	if err != nil {
		t.Fatal(err)
	}
	eventually(t, "the build's child to end", func() bool { return errors.Is(syscall.Kill(pid, 0), syscall.ESRCH) })
}

func TestAPublishCutOffByAStopIsBuiltAfterTheRestart(t *testing.T) {
	p, cms := newTestPublisher(t, `while [ ! -e go ]; do sleep 0.02; done`)
	stop := start(t, p)

	p.enqueue(4, "manual")
	eventually(t, "the build", func() bool { return p.stateOf(4) == stateRunning })
	stop()
	interrupted := p.lastRelease

	if state := p.stateOf(4); state != stateQueued {
		t.Fatalf("after the stop the publish is %q", state)
	}
	for _, request := range cms.received() {
		t.Errorf("the CMS heard about the interrupted build: %v", request)
	}

	// The next container: same state file, and this time the build at start is on.
	restarted := newPublisher(p.cfg, p.cms, p.log)
	restarted.cfg.buildOnStart = true
	if err := restarted.restore(); err != nil {
		t.Fatal(err)
	}
	if err := os.WriteFile(filepath.Join(p.cfg.workDir, "go"), nil, 0o600); err != nil {
		t.Fatal(err)
	}
	start(t, restarted)

	callback := cms.waitFor(t, "/cms-api/v1/publishes/4/status")
	if callback.Body["result"] != "SUCCESS" {
		t.Errorf("callback %v", callback.Body)
	}
	// The cut-off build may have left its release half installed: the restart never reuses its id.
	if callback.Body["release"] == interrupted {
		t.Errorf("the restart reused the release %v", interrupted)
	}
	// The rebuilt publish was the build at start: no second build is recorded.
	time.Sleep(100 * time.Millisecond)
	for _, request := range cms.received() {
		if request.URI == "/cms-api/v1/publishes" {
			t.Errorf("an extra build at start: %v", request.Body)
		}
	}
}

func TestARunningPublishInTheStateFileIsQueuedAgain(t *testing.T) {
	p, _ := newTestPublisher(t, `true`)
	if err := os.MkdirAll(filepath.Dir(p.cfg.stateFile), 0o700); err != nil {
		t.Fatal(err)
	}
	state := `{"publishes":{"5":{"state":"running"},"6":{"state":"success","release":"r20261207200000-abc1234"}}}`
	if err := os.WriteFile(p.cfg.stateFile, []byte(state), 0o600); err != nil {
		t.Fatal(err)
	}
	if err := p.restore(); err != nil {
		t.Fatal(err)
	}
	if p.stateOf(5) != stateQueued || p.stateOf(6) != stateSuccess {
		t.Errorf("restored %q and %q", p.stateOf(5), p.stateOf(6))
	}
}

func TestTheBuildAtStartIsRecordedInTheCMS(t *testing.T) {
	p, cms := newTestPublisher(t, `printf '{"export":{"contentHash":"sha256:start"}}' > source.json`)
	p.cfg.buildOnStart = true
	start(t, p)

	record := cms.waitFor(t, "/cms-api/v1/publishes")
	if record.Body["trigger"] != "start" || record.Body["result"] != "SUCCESS" || record.Body["contentHash"] != "sha256:start" {
		t.Errorf("start record %v", record.Body)
	}
	if release, _ := record.Body["release"].(string); !releasePattern.MatchString(release) {
		t.Errorf("release %q", release)
	}
}

func TestAReportIsRetriedOnlyWhenTheCMSMayTakeItLater(t *testing.T) {
	cases := map[string]struct {
		statuses []int
		attempts int
	}{
		"unavailable, then accepted": {[]int{503, 429, 200}, 3},
		"refused":                    {[]int{422}, 1},
		"never available":            {[]int{502}, 4},
	}
	for name, c := range cases {
		t.Run(name, func(t *testing.T) {
			p, cms := newTestPublisher(t, `true`)
			cms.statuses = c.statuses
			p.report(context.Background(), "/cms-api/v1/publishes/1/status", map[string]any{"result": "SUCCESS"})
			if got := len(cms.received()); got != c.attempts {
				t.Errorf("%d attempts, want %d", got, c.attempts)
			}
		})
	}
}

func TestTwoBuildsWithinOneSecondGetDifferentReleases(t *testing.T) {
	p, _ := newTestPublisher(t, `true`)
	base := time.Date(2026, 12, 7, 20, 45, 0, 900_000_000, time.UTC)
	calls := 0
	p.now = func() time.Time {
		calls++
		return base.Add(time.Duration(calls/3) * 50 * time.Millisecond)
	}
	first := p.nextRelease(context.Background())
	second := p.nextRelease(context.Background())
	if first != "r20261207204500-abc1234" || second != "r20261207204501-abc1234" {
		t.Errorf("releases %q and %q", first, second)
	}
}

func TestOnlyTheNewestFinishedPublishesAreKept(t *testing.T) {
	p, _ := newTestPublisher(t, `true`)
	for id := 1; id <= keptPublishes+5; id++ {
		p.publishes[id] = &record{State: stateSuccess}
	}
	p.publishes[1].State = stateQueued
	p.prune()
	if _, ok := p.lookup(1); !ok {
		t.Error("a queued publish was pruned")
	}
	// 204 finished publishes: the four oldest go.
	for id := 2; id <= 5; id++ {
		if _, ok := p.lookup(id); ok {
			t.Errorf("publish %d was kept", id)
		}
	}
	if len(p.publishes) != keptPublishes+1 {
		t.Errorf("%d publishes kept", len(p.publishes))
	}
}

func TestAFinishedPublishIsNotBuiltAgain(t *testing.T) {
	p, cms := newTestPublisher(t, `echo "$1" >> builds.txt`)
	start(t, p)

	p.enqueue(1, "manual")
	cms.waitFor(t, "/cms-api/v1/publishes/1/status")
	if state, err := p.enqueue(1, "manual"); !errors.Is(err, errFinished) || state != stateSuccess {
		t.Fatalf("posting a finished publish again: %q, %v", state, err)
	}
	time.Sleep(100 * time.Millisecond)
	if builds := strings.Fields(readFile(t, filepath.Join(p.cfg.workDir, "builds.txt"))); len(builds) != 1 {
		t.Errorf("builds %v", builds)
	}
}

func TestAPublishIsAcceptedOnlyWhenTheStateIsSaved(t *testing.T) {
	p, _ := newTestPublisher(t, `true`)
	// The state's directory is a file: the state cannot be written.
	if err := os.WriteFile(filepath.Dir(p.cfg.stateFile), nil, 0o600); err != nil {
		t.Fatal(err)
	}
	if _, err := p.enqueue(1, "manual"); err == nil {
		t.Fatal("accepted without a saved state")
	}
	if _, ok := p.lookup(1); ok {
		t.Error("the refused publish stays in memory")
	}
}

func TestTheMessageOfALargeFailedBatchFitsTheCMS(t *testing.T) {
	batch := make([]int, 60)
	for index := range batch {
		batch[index] = 1_000_000_001 + index
	}
	out := outcome{message: "The build failed (exit status 1). The previous release stays live.", log: strings.Repeat("ž log line\n", 400)}
	message := out.messageFor(batch)
	if length := len([]rune(message)); length > maxMessage {
		t.Errorf("%d characters", length)
	}
	if !strings.HasPrefix(message, out.message+" Built together with 60 publishes (1000000001 to 1000000060).\n") || !strings.HasSuffix(message, "ž log line") {
		t.Errorf("message %q", message[:200])
	}
	if got := (outcome{message: "Release r1."}).messageFor([]int{2, 3}); got != "Release r1. Built together with publishes [2 3]." {
		t.Errorf("message %q", got)
	}
}

// A stop (SIGTERM cancels the run context) right after a build must not drop its report: the CMS would keep the publish
// running until its stale limit although the release is live.
func TestTheReportOfAFinishedBuildSurvivesAStop(t *testing.T) {
	p, cms := newTestPublisher(t, `true`)
	cms.statuses = []int{503, 201}
	p.retryDelays = []time.Duration{100 * time.Millisecond}
	ctx, cancel := context.WithCancel(context.Background())

	p.buildAtStart(ctx, false)
	cancel()
	p.reports.Wait()

	if got := len(cms.received()); got != 2 {
		t.Errorf("%d attempts after the stop, want the retry that the CMS accepts (2)", got)
	}
}
