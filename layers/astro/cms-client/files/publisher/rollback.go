package main

import (
	"context"
	"encoding/json"
	"errors"
	"io"
	"io/fs"
	"net/http"
	"os"
	"path/filepath"
	"regexp"
	"strings"
)

// getRelease answers the release the site serves (`current` of the release layout), `null` before the first release. The
// CMS asks it after a rollback whose answer was lost: the site's own /.well-known/release may be behind basic auth on staging.
func (p *publisher) getRelease(w http.ResponseWriter, _ *http.Request) {
	target, err := os.Readlink(filepath.Join(p.cfg.siteRoot, "current"))
	switch {
	case errors.Is(err, fs.ErrNotExist):
		writeJSON(w, http.StatusOK, map[string]any{"current": nil})
	case err != nil:
		p.log.Error("cannot read the live release", "error", err.Error())
		writeJSON(w, http.StatusInternalServerError, map[string]any{"message": "The publisher cannot read the live release."})
	default:
		writeJSON(w, http.StatusOK, map[string]any{"current": filepath.Base(target)})
	}
}

// A release of the site, as static-site-release.sh names them: one safe path component (`r<UTC time>-<commit>` from the
// publisher, other names from earlier Jenkins deploys).
var releaseName = regexp.MustCompile(`^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$`)

// postRollback switches the site to an earlier release (ADR-0010, Decision 7): `{"to": "<release>"}`, or the release before
// the live one without `to`. The files of the site belong to the publisher, so it is the one to switch them.
func (p *publisher) postRollback(w http.ResponseWriter, r *http.Request) {
	var body struct {
		To string `json:"to"`
	}
	decoder := json.NewDecoder(io.LimitReader(r.Body, 4<<10))
	if err := decoder.Decode(&body); (err != nil && err != io.EOF) || decoder.Decode(&struct{}{}) != io.EOF {
		writeJSON(w, http.StatusUnprocessableEntity, map[string]any{"message": "The body is not one JSON object of the publisher API."})
		return
	}
	to := body.To
	if to == "" {
		to = "previous"
	}
	if to != "previous" && (!releaseName.MatchString(to) || strings.HasSuffix(to, ".partial")) {
		writeJSON(w, http.StatusUnprocessableEntity, map[string]any{"message": "to must be the id of a release of the site."})
		return
	}
	status, answer := p.rollback(to)
	writeJSON(w, status, answer)
}

// rollback runs `publish-build.sh --rollback <to>` (static-site-release.sh rollback under the lock of the release layout) when
// the publisher neither builds nor has a publish waiting, which would replace the rolled back release at once. The release
// it switched to is live until the next publish or deploy; the nightly build, the comparison and a restart of the same
// container leave it alone.
func (p *publisher) rollback(to string) (int, map[string]any) {
	if !p.work.TryLock() {
		return http.StatusConflict, map[string]any{"message": "A build runs; roll back after it."}
	}
	defer p.work.Unlock()
	p.mu.Lock()
	waiting := p.startDue
	for _, r := range p.publishes {
		waiting = waiting || r.State == stateQueued
	}
	p.mu.Unlock()
	if waiting {
		return http.StatusConflict, map[string]any{"message": "A publish waits to be built and would replace the rollback at once; roll back after it."}
	}

	// Not the request's context: a rollback cut off by a closed connection would leave the switch to chance.
	result := p.runScript(context.Background(), []string{"--rollback", to}, nil)
	previous, current := outputValue(result.output, "previous"), outputValue(result.output, "current")
	switch {
	case result.exitCode == exitNoRelease:
		return http.StatusUnprocessableEntity, map[string]any{"message": lastRunes(result.output, 500)}
	case result.err != nil || current == "":
		p.log.Error("the rollback failed", "to", to, "output", lastRunes(result.output, 8000))
		return http.StatusInternalServerError, map[string]any{"message": "The rollback failed: " + lastRunes(result.output, 1000)}
	}

	p.mu.Lock()
	p.live = liveRelease{Release: current, RolledBack: true, Container: p.cfg.container}
	p.save()
	p.mu.Unlock()
	p.log.Info("rolled back", "previous", previous, "current", current)
	return http.StatusOK, map[string]any{"previous": previous, "current": current}
}

// outputValue is the value of the last `<key>=<value>` line of a script's output.
func outputValue(output, key string) string {
	value := ""
	for line := range strings.Lines(output) {
		if rest, ok := strings.CutPrefix(strings.TrimSpace(line), key+"="); ok {
			value = rest
		}
	}
	return value
}
