package main

import (
	"path/filepath"
	"strings"
	"testing"
	"time"
)

// The build script of these tests logs each run as "<argument> force=<PUBLISHER_FORCE> hash=<PUBLISHER_COMPARE_HASH>", writes
// the content hash of a build and ends a comparison with the code in compare-exit.
const guardScript = `
echo "$1 force=${PUBLISHER_FORCE:-0} hash=${PUBLISHER_COMPARE_HASH:-}" >> runs.txt
if [ "$1" = --compare ]; then exit "$(cat compare-exit 2>/dev/null || echo 0)"; fi
printf '{"export":{"contentHash":"sha256:%s"}}' "$(wc -l < runs.txt | tr -d ' ')" > source.json
`

func runs(t *testing.T, p *publisher) []string {
	t.Helper()
	return strings.Split(strings.TrimSpace(readFile(t, filepath.Join(p.cfg.workDir, "runs.txt"))), "\n")
}

func waitForRuns(t *testing.T, p *publisher, count int) []string {
	t.Helper()
	eventually(t, "run "+string(rune('0'+count)), func() bool {
		data := readFileOrEmpty(filepath.Join(p.cfg.workDir, "runs.txt"))
		return strings.Count(data, "\n") >= count
	})
	return runs(t, p)
}

func incrementalPublisher(t *testing.T) (*publisher, *fakeCMS) {
	t.Helper()
	p, cms := newTestPublisher(t, guardScript)
	p.cfg.incremental = true
	p.cfg.buildOnStart = true
	p.cfg.forceInterval = time.Hour
	p.cfg.compareInterval = time.Hour
	return p, cms
}

func TestWithIncrementalBuildsTheFirstBuildIsForcedAndPublishesAreNot(t *testing.T) {
	p, cms := incrementalPublisher(t)
	start(t, p)

	cms.waitFor(t, "/cms-api/v1/publishes")
	p.enqueue(1, "auto")
	cms.waitFor(t, "/cms-api/v1/publishes/1/status")

	got := runs(t, p)
	if len(got) != 2 || !strings.HasSuffix(strings.Fields(got[0])[1], "force=1") || strings.Fields(got[1])[1] != "force=0" {
		t.Errorf("runs %q", got)
	}
}

func TestAForcedBuildRunsWhenItIsDue(t *testing.T) {
	p, cms := incrementalPublisher(t)
	p.cfg.forceInterval = 200 * time.Millisecond
	start(t, p)

	cms.waitFor(t, "/cms-api/v1/publishes")
	got := waitForRuns(t, p, 2)
	if !strings.Contains(got[1], "force=1") {
		t.Errorf("runs %q", got)
	}
	if strings.Count(strings.Join(cmsURIs(cms), " "), "/cms-api/v1/publishes") != 1 {
		t.Errorf("the nightly build was reported to the CMS: %v", cmsURIs(cms))
	}
}

func TestAnIncrementalReleaseIsComparedWithAForcedBuild(t *testing.T) {
	cases := map[string]struct {
		exit      string
		nextForce bool // the comparison asks for a forced build at once
		judged    bool // the release is not compared again
	}{
		"identical":       {exit: "0", judged: true},
		"different":       {exit: "10", nextForce: true},
		"content changed": {exit: "11"},
	}
	for name, c := range cases {
		t.Run(name, func(t *testing.T) {
			p, cms := incrementalPublisher(t)
			p.cfg.compareInterval = 50 * time.Millisecond
			writeFile(t, filepath.Join(p.cfg.workDir, "compare-exit"), c.exit)
			start(t, p)

			cms.waitFor(t, "/cms-api/v1/publishes")
			p.enqueue(1, "auto")
			got := waitForRuns(t, p, 3)
			if !strings.HasPrefix(got[2], "--compare force=0 hash=sha256:2") {
				t.Fatalf("runs %q", got)
			}
			if c.nextForce {
				if got = waitForRuns(t, p, 4); !strings.Contains(got[3], "force=1") {
					t.Errorf("after a difference: %q", got)
				}
				return
			}
			// The comparison has ended when it judged the release or put the next one off by an hour. Its script takes any
			// time on a loaded machine, so the test waits for that end instead of a fixed time.
			var judged bool
			var wait time.Duration
			eventually(t, "the end of the comparison", func() bool {
				p.mu.Lock()
				defer p.mu.Unlock()
				judged, wait = p.compared == p.live.Release, p.nextCompare.Sub(p.now())
				return judged || wait > 30*time.Minute
			})
			if judged != c.judged || (wait > 30*time.Minute) == c.judged {
				t.Errorf("judged %v, next comparison in %s", judged, wait)
			}
		})
	}
}

func TestAForcedReleaseIsNotCompared(t *testing.T) {
	p, cms := incrementalPublisher(t)
	p.cfg.compareInterval = 50 * time.Millisecond
	start(t, p)

	cms.waitFor(t, "/cms-api/v1/publishes")
	time.Sleep(200 * time.Millisecond)
	if got := runs(t, p); len(got) != 1 {
		t.Errorf("runs %q", got)
	}
}
