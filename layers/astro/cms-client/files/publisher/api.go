package main

import (
	"crypto/subtle"
	"encoding/json"
	"io"
	"net/http"
	"regexp"
	"strconv"
)

// The publisher API on the project network (docs/contract.md of the monorepo, "Publisher API"). Every route except /healthz
// takes `Authorization: Bearer <PUBLISHER_TOKEN>`.
func (p *publisher) api() http.Handler {
	mux := http.NewServeMux()
	mux.HandleFunc("GET /healthz", func(w http.ResponseWriter, _ *http.Request) {
		writeJSON(w, http.StatusOK, map[string]any{"status": "ok"})
	})
	mux.Handle("POST /publishes", p.authenticated(p.postPublish))
	mux.Handle("GET /publishes/{id}", p.authenticated(p.getPublish))
	return mux
}

func (p *publisher) authenticated(next http.HandlerFunc) http.Handler {
	expected := []byte("Bearer " + p.cfg.token)
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if subtle.ConstantTimeCompare([]byte(r.Header.Get("Authorization")), expected) != 1 {
			writeJSON(w, http.StatusUnauthorized, map[string]any{"message": "Unauthenticated."})
			return
		}
		next(w, r)
	})
}

var triggerPattern = regexp.MustCompile(`^[a-z]{1,20}$`)

func (p *publisher) postPublish(w http.ResponseWriter, r *http.Request) {
	var body struct {
		PublishID *int64 `json:"publishId"`
		Trigger   string `json:"trigger"`
		PageIDs   []int  `json:"pageIds"`
	}
	if err := json.NewDecoder(io.LimitReader(r.Body, 64<<10)).Decode(&body); err != nil {
		writeJSON(w, http.StatusUnprocessableEntity, map[string]any{"message": "The body is not a JSON object of the publisher API."})
		return
	}
	if body.PublishID == nil || *body.PublishID < 1 || *body.PublishID > 1<<31-1 {
		writeJSON(w, http.StatusUnprocessableEntity, map[string]any{"message": "publishId must be a positive integer."})
		return
	}
	if body.Trigger != "" && !triggerPattern.MatchString(body.Trigger) {
		writeJSON(w, http.StatusUnprocessableEntity, map[string]any{"message": "trigger must be a lowercase word."})
		return
	}

	id := int(*body.PublishID)
	state := p.enqueue(id, body.Trigger)
	// The changed pages are for the log only: the build decides by content what changed (ADR-0010, Decision 10).
	p.log.Info("publish received", "publishId", id, "trigger", body.Trigger, "pageIds", body.PageIDs[:min(len(body.PageIDs), 50)], "state", state)
	writeJSON(w, http.StatusAccepted, map[string]any{"publishId": id, "state": state})
}

func (p *publisher) getPublish(w http.ResponseWriter, r *http.Request) {
	id, err := strconv.Atoi(r.PathValue("id"))
	var found record
	ok := false
	if err == nil && id > 0 {
		found, ok = p.lookup(id)
	}
	if !ok {
		writeJSON(w, http.StatusNotFound, map[string]any{"message": "Unknown publish."})
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{
		"publishId": id,
		"state":     found.State,
		"release":   nilIfEmpty(found.Release),
		"message":   nilIfEmpty(found.Message),
	})
}

func writeJSON(w http.ResponseWriter, status int, body any) {
	w.Header().Set("Content-Type", "application/json")
	w.Header().Set("Cache-Control", "no-store")
	w.WriteHeader(status)
	_ = json.NewEncoder(w).Encode(body)
}
