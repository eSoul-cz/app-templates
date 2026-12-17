package main

import (
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"
)

func call(t *testing.T, p *publisher, method, path, token, body string) (int, map[string]any) {
	t.Helper()
	request := httptest.NewRequest(method, path, strings.NewReader(body))
	if token != "" {
		request.Header.Set("Authorization", "Bearer "+token)
	}
	recorder := httptest.NewRecorder()
	p.api().ServeHTTP(recorder, request)
	var decoded map[string]any
	_ = json.Unmarshal(recorder.Body.Bytes(), &decoded)
	return recorder.Code, decoded
}

func TestTheAPIAnswersOnlyTheCMSToken(t *testing.T) {
	p, _ := newTestPublisher(t, `true`)
	for _, token := range []string{"", "wrong", "publisher-token "} {
		if status, _ := call(t, p, "POST", "/publishes", token, `{"publishId":1}`); status != http.StatusUnauthorized {
			t.Errorf("token %q: %d", token, status)
		}
		if status, _ := call(t, p, "GET", "/publishes/1", token, ""); status != http.StatusUnauthorized {
			t.Errorf("token %q: %d", token, status)
		}
		if status, _ := call(t, p, "POST", "/rollbacks", token, `{}`); status != http.StatusUnauthorized {
			t.Errorf("rollback, token %q: %d", token, status)
		}
		if status, _ := call(t, p, "GET", "/release", token, ""); status != http.StatusUnauthorized {
			t.Errorf("release, token %q: %d", token, status)
		}
	}
	if _, ok := p.lookup(1); ok {
		t.Error("an unauthenticated publish was queued")
	}
	if status, body := call(t, p, "GET", "/healthz", "", ""); status != http.StatusOK || body["status"] != "ok" {
		t.Errorf("healthz %d %v", status, body)
	}
}

func TestAPublishIsQueuedOnceAndCanBeAskedFor(t *testing.T) {
	p, _ := newTestPublisher(t, `true`)

	if status, body := call(t, p, "GET", "/publishes/42", "publisher-token", ""); status != http.StatusNotFound {
		t.Errorf("unknown publish: %d %v", status, body)
	}
	for range 2 {
		status, body := call(t, p, "POST", "/publishes", "publisher-token", `{"publishId":42,"trigger":"auto","pageIds":[1,7]}`)
		if status != http.StatusAccepted || body["publishId"] != float64(42) || body["state"] != "queued" {
			t.Errorf("post: %d %v", status, body)
		}
	}
	if len(p.publishes) != 1 {
		t.Errorf("%d publishes", len(p.publishes))
	}

	status, body := call(t, p, "GET", "/publishes/42", "publisher-token", "")
	want := map[string]any{"publishId": float64(42), "state": "queued", "release": nil, "message": nil}
	if status != http.StatusOK || len(body) != len(want) {
		t.Fatalf("get: %d %v", status, body)
	}
	for key, value := range want {
		if body[key] != value {
			t.Errorf("%s = %v, want %v", key, body[key], value)
		}
	}
}

func TestAFinishedPublishIsRefusedWithConflict(t *testing.T) {
	p, _ := newTestPublisher(t, `true`)
	p.publishes[9] = &record{State: stateFailed}
	status, body := call(t, p, "POST", "/publishes", "publisher-token", `{"publishId":9}`)
	if status != http.StatusConflict || !strings.Contains(body["message"].(string), "a new attempt is a new publish") {
		t.Errorf("%d %v", status, body)
	}
}

func TestAnInvalidPublishIsRefused(t *testing.T) {
	p, _ := newTestPublisher(t, `true`)
	for _, body := range []string{
		``,
		`not json`,
		`{}`,
		`{"publishId":0}`,
		`{"publishId":-3}`,
		`{"publishId":"5"}`,
		`{"publishId":1.5}`,
		`{"publishId":99999999999}`,
		`{"publishId":5,"trigger":"Rebuild now"}`,
		`{"publishId":5,"pageIds":"all"}`,
		`{"publishId":5} {"publishId":6}`,
		`{"publishId":5} junk`,
	} {
		if status, _ := call(t, p, "POST", "/publishes", "publisher-token", body); status != http.StatusUnprocessableEntity {
			t.Errorf("body %q: %d", body, status)
		}
	}
	if len(p.publishes) != 0 {
		t.Errorf("queued %v", p.publishes)
	}
	if status, _ := call(t, p, "DELETE", "/publishes/5", "publisher-token", ""); status != http.StatusMethodNotAllowed {
		t.Errorf("DELETE: %d", status)
	}
}
