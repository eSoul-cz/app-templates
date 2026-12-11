package main

import (
	"context"
	"net/http"
	"os"
	"path/filepath"
	"strings"
	"testing"
	"time"
)

// The build script of these tests logs each run as "<arguments> expect=<PUBLISHER_EXPECT_CURRENT>". A rollback switches to
// r1 (previous) or to the release it names, r9 does not exist; a build waits for the file `go` when `hold` exists; a run
// with PUBLISHER_EXPECT_CURRENT finds the site rolled back when `rolled-back` exists.
const rollbackScript = `
echo "$* expect=${PUBLISHER_EXPECT_CURRENT:-}" >> runs.txt
if [ "$1" = --rollback ]; then
    if [ "$2" = r9 ]; then echo "Release r9 does not exist."; exit 13; fi
    to=$2; [ "$to" = previous ] && to=r1
    echo "static-site-release: switching" >&2
    printf 'previous=r2\ncurrent=%s\n' "$to"
    exit 0
fi
if [ -n "${PUBLISHER_EXPECT_CURRENT:-}" ] && [ -e rolled-back ]; then echo "The site serves r1, not r2: it was rolled back."; exit 12; fi
if [ -e hold ]; then touch started; while [ ! -e go ]; do sleep 0.01; done; fi
printf '{"export":{"contentHash":"sha256:x"}}' > source.json
`

func TestARollbackSwitchesTheSiteAndIsLiveUntilTheNextPublish(t *testing.T) {
	p, cms := newTestPublisher(t, rollbackScript)

	status, body := call(t, p, "POST", "/rollbacks", "publisher-token", "")
	if status != http.StatusOK || body["previous"] != "r2" || body["current"] != "r1" {
		t.Fatalf("default rollback: %d %v", status, body)
	}
	if status, body = call(t, p, "POST", "/rollbacks", "publisher-token", `{"to":"r20261208101500-abc1234"}`); status != http.StatusOK || body["current"] != "r20261208101500-abc1234" {
		t.Fatalf("rollback to a release: %d %v", status, body)
	}
	if got := runs(t, p); len(got) != 2 || got[0] != "--rollback previous expect=" || got[1] != "--rollback r20261208101500-abc1234 expect=" {
		t.Errorf("runs %q", got)
	}
	if p.live != (liveRelease{Release: "r20261208101500-abc1234", RolledBack: true, Container: "container-1"}) || !strings.Contains(readFile(t, p.cfg.stateFile), `"rolledBack":true`) {
		t.Errorf("live %+v, state %s", p.live, readFile(t, p.cfg.stateFile))
	}

	start(t, p)
	p.enqueue(1, "manual")
	cms.waitFor(t, "/cms-api/v1/publishes/1/status")
	p.mu.Lock()
	defer p.mu.Unlock()
	if p.live.RolledBack || p.live.Release != p.lastRelease {
		t.Errorf("after the next publish: %+v", p.live)
	}
}

func TestARollbackNamesAReleaseOfTheSite(t *testing.T) {
	p, _ := newTestPublisher(t, rollbackScript)
	for _, body := range []string{`{"to":"r9"}`, `{"to":"../r1"}`, `{"to":"r1.partial"}`, `{"to":7}`, `[]`, `{} {}`} {
		if status, answer := call(t, p, "POST", "/rollbacks", "publisher-token", body); status != http.StatusUnprocessableEntity || answer["message"] == "" {
			t.Errorf("%s: %d %v", body, status, answer)
		}
	}
	if got := runs(t, p); len(got) != 1 || !strings.HasPrefix(got[0], "--rollback r9 ") {
		t.Errorf("runs %q", got)
	}
	if p.live.RolledBack {
		t.Error("a refused rollback was recorded")
	}
}

func TestARollbackWaitsForTheBuildAndForWaitingPublishes(t *testing.T) {
	p, cms := newTestPublisher(t, rollbackScript)
	dir := p.cfg.workDir

	// A queued publish would replace the rollback at once.
	p.enqueue(1, "manual")
	if status, body := call(t, p, "POST", "/rollbacks", "publisher-token", ""); status != http.StatusConflict {
		t.Errorf("with a waiting publish: %d %v", status, body)
	}

	writeFile(t, filepath.Join(dir, "hold"), "")
	start(t, p)
	eventually(t, "the build", func() bool { _, err := os.Stat(filepath.Join(dir, "started")); return err == nil })
	if status, body := call(t, p, "POST", "/rollbacks", "publisher-token", ""); status != http.StatusConflict {
		t.Errorf("during a build: %d %v", status, body)
	}
	writeFile(t, filepath.Join(dir, "go"), "")
	cms.waitFor(t, "/cms-api/v1/publishes/1/status")
	eventually(t, "an idle publisher", func() bool {
		status, _ := call(t, p, "POST", "/rollbacks", "publisher-token", "")
		return status == http.StatusOK
	})
}

// After a rollback the nightly build and the comparison wait for the next publish: either would replace or misjudge the
// release a person chose. A rollback on the server, outside the publisher, is found by the script (exit 12).
func TestTheGuardsLeaveARolledBackSiteAlone(t *testing.T) {
	p, _ := newTestPublisher(t, rollbackScript)
	p.cfg.incremental = true
	p.cfg.forceInterval = time.Hour
	p.cfg.compareInterval = time.Hour
	dir := p.cfg.workDir
	past := time.Now().Add(-time.Minute)
	ctx := context.Background()

	// By the API: nothing is due.
	p.live, p.nextForce, p.nextCompare = liveRelease{Release: "r1", RolledBack: true}, past, past
	if p.guard(ctx) || p.guardTimer() != nil {
		t.Error("a guard is due on a site rolled back through the API")
	}

	// On the server: the nightly build finds it and is not retried.
	writeFile(t, filepath.Join(dir, "rolled-back"), "")
	p.live = liveRelease{Release: "r2", ContentHash: "sha256:x", Incremental: true}
	if !p.guard(ctx) || !p.live.RolledBack || p.nextForce != past {
		t.Errorf("nightly: live %+v, next forced build %s", p.live, p.nextForce)
	}
	if p.guard(ctx) || p.guardTimer() != nil {
		t.Error("a guard is due after the nightly build found the rollback")
	}

	// On the server: the comparison finds it and does not judge the release.
	p.live, p.nextForce = liveRelease{Release: "r2", ContentHash: "sha256:x", Incremental: true}, time.Now().Add(time.Hour)
	if !p.guard(ctx) || !p.live.RolledBack || p.compared != "" {
		t.Errorf("comparison: live %+v, compared %q", p.live, p.compared)
	}
	if got := runs(t, p); len(got) != 2 || !strings.HasSuffix(got[0], " expect=r2") || !strings.HasPrefix(got[1], "--compare expect=r2") {
		t.Errorf("runs %q", got)
	}
}

// A restart of the container that rolled the site back (or found it rolled back) keeps the rollback; a deploy creates a new
// container, which builds at start, so a release of the deployed commit goes live. A restart also finds a rollback that a
// person made on the server. The publisher before the restart leaves its state in the state file, as a real one does.
func TestARestartKeepsARollbackAndADeployEndsIt(t *testing.T) {
	cases := map[string]struct {
		live        liveRelease // in the state file
		container   string      // of the publisher that starts
		rolledBack  bool        // the site serves another release than live.Release
		builds      bool
		wantExpect  string
		stillRolled bool
	}{
		"rolled back, a restart":                {live: liveRelease{Release: "r1", RolledBack: true, Container: "container-1"}, container: "container-1", stillRolled: true},
		"rolled back, a deploy":                 {live: liveRelease{Release: "r1", RolledBack: true, Container: "container-1"}, container: "container-2", builds: true},
		"rolled back on the server, a restart":  {live: liveRelease{Release: "r2", Container: "container-1"}, container: "container-1", rolledBack: true, wantExpect: "r2", stillRolled: true},
		"rolled back on the server, a deploy":   {live: liveRelease{Release: "r2", Container: "container-1"}, container: "container-2", rolledBack: true, builds: true},
		"built, a restart":                      {live: liveRelease{Release: "r2", Container: "container-1"}, container: "container-1", builds: true, wantExpect: "r2"},
		"rolled back, a container with no name": {live: liveRelease{Release: "r1", RolledBack: true}, container: "", builds: true},
	}
	for name, c := range cases {
		t.Run(name, func(t *testing.T) {
			before, cms := newTestPublisher(t, rollbackScript)
			before.mu.Lock()
			before.live = c.live
			if err := before.save(); err != nil {
				t.Fatal(err)
			}
			before.mu.Unlock()
			if c.rolledBack {
				writeFile(t, filepath.Join(before.cfg.workDir, "rolled-back"), "")
			}

			cfg := before.cfg
			cfg.container, cfg.buildOnStart = c.container, true
			p := newPublisher(cfg, cfg.cms, before.log)
			p.retryDelays = before.retryDelays
			if err := p.restore(); err != nil {
				t.Fatal(err)
			}
			start(t, p)
			switch {
			case c.builds:
				cms.waitFor(t, "/cms-api/v1/publishes")
			case c.wantExpect != "":
				// The check at start finds the rollback.
				eventually(t, "the rollback found at start", func() bool {
					p.mu.Lock()
					defer p.mu.Unlock()
					return p.live.RolledBack
				})
			default:
				// Nothing may run: a wrong build gets the time to start.
				time.Sleep(300 * time.Millisecond)
			}

			got := strings.TrimSpace(readFileOrEmpty(filepath.Join(cfg.workDir, "runs.txt")))
			reported := strings.Contains(strings.Join(cmsURIs(cms), " "), "/cms-api/v1/publishes")
			ran := c.builds || c.wantExpect != ""
			if c.builds != reported || (got != "") != ran || (ran && !strings.HasSuffix(got, " expect="+c.wantExpect)) {
				t.Errorf("runs %q, reported %v", got, reported)
			}
			p.mu.Lock()
			defer p.mu.Unlock()
			if p.live.RolledBack != c.stillRolled {
				t.Errorf("live %+v", p.live)
			}
		})
	}
}

// GET /release names the release the site serves, for the CMS's check after a rollback whose answer was lost.
func TestTheAPINamesTheLiveRelease(t *testing.T) {
	p, _ := newTestPublisher(t, rollbackScript)
	if status, body := call(t, p, "GET", "/release", "publisher-token", ""); status != http.StatusOK || len(body) != 1 || body["current"] != nil {
		t.Errorf("before the first release: %d %v", status, body)
	}

	site := p.cfg.siteRoot
	for _, release := range []string{"r20261208101500-abc1234", "r20261208111500-abc1234"} {
		if err := os.MkdirAll(filepath.Join(site, "releases", release), 0o700); err != nil {
			t.Fatal(err)
		}
	}
	if err := os.Symlink("releases/r20261208101500-abc1234", filepath.Join(site, "current")); err != nil {
		t.Fatal(err)
	}
	if status, body := call(t, p, "GET", "/release", "publisher-token", ""); status != http.StatusOK || body["current"] != "r20261208101500-abc1234" {
		t.Errorf("live release: %d %v", status, body)
	}
	if status, _ := call(t, p, "GET", "/release", "wrong", ""); status != http.StatusUnauthorized {
		t.Errorf("wrong token: %d", status)
	}
}
