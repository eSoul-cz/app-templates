package main

import (
	"context"
	"encoding/json"
	"io"
	"log/slog"
	"net"
	"net/http"
	"net/http/fcgi"
	"os"
	"path/filepath"
	"sync"
	"testing"
	"time"
)

// cmsRequest is a request the fake CMS received over FastCGI.
type cmsRequest struct {
	Method, URI, Authorization string
	Body                       map[string]any
}

// fakeCMS is PHP-FPM's side of the protocol, from Go's own FastCGI server.
type fakeCMS struct {
	mu       sync.Mutex
	requests []cmsRequest
	// Answers to POST requests, in order; the last one repeats. Empty: 200.
	statuses []int
	export   string
}

func startCMS(t *testing.T) (*fakeCMS, fcgiTarget) {
	t.Helper()
	cms := &fakeCMS{export: `{"export":{"contentHash":"sha256:abc"}}`}
	listener, err := net.Listen("tcp", "127.0.0.1:0")
	if err != nil {
		t.Fatal(err)
	}
	t.Cleanup(func() { _ = listener.Close() })
	go func() { _ = fcgi.Serve(listener, cms) }()
	return cms, fcgiTarget{addr: listener.Addr().String(), scriptFile: "/var/www/public/index.php", docRoot: "/var/www/public", host: "cms.test", timeout: 5 * time.Second}
}

func (c *fakeCMS) ServeHTTP(w http.ResponseWriter, r *http.Request) {
	raw, _ := io.ReadAll(r.Body)
	var body map[string]any
	_ = json.Unmarshal(raw, &body)
	c.mu.Lock()
	c.requests = append(c.requests, cmsRequest{Method: r.Method, URI: r.URL.RequestURI(), Authorization: r.Header.Get("Authorization"), Body: body})
	status := http.StatusOK
	if r.Method == http.MethodPost && len(c.statuses) > 0 {
		status = c.statuses[0]
		if len(c.statuses) > 1 {
			c.statuses = c.statuses[1:]
		}
	}
	export := c.export
	c.mu.Unlock()

	w.Header().Set("Content-Type", "application/json")
	w.Header().Set("X-Seen-Host", r.Host)
	w.WriteHeader(status)
	if r.Method == http.MethodGet {
		_, _ = io.WriteString(w, export)
	}
}

func (c *fakeCMS) received() []cmsRequest {
	c.mu.Lock()
	defer c.mu.Unlock()
	return append([]cmsRequest(nil), c.requests...)
}

// waitFor polls until the CMS received a request to uri, and returns it.
func (c *fakeCMS) waitFor(t *testing.T, uri string) cmsRequest {
	t.Helper()
	var found cmsRequest
	eventually(t, "a request to "+uri, func() bool {
		for _, request := range c.received() {
			if request.URI == uri {
				found = request
				return true
			}
		}
		return false
	})
	return found
}

func eventually(t *testing.T, what string, condition func() bool) {
	t.Helper()
	deadline := time.Now().Add(10 * time.Second)
	for !condition() {
		if time.Now().After(deadline) {
			t.Fatalf("timed out waiting for %s", what)
		}
		time.Sleep(10 * time.Millisecond)
	}
}

// newTestPublisher makes a publisher whose build is the given shell script, run in a temporary app directory.
func newTestPublisher(t *testing.T, script string) (*publisher, *fakeCMS) {
	t.Helper()
	dir := t.TempDir()
	if err := os.WriteFile(filepath.Join(dir, "build.sh"), []byte(script), 0o600); err != nil {
		t.Fatal(err)
	}
	cms, target := startCMS(t)
	cfg := config{
		apiAddr:       "127.0.0.1:0",
		gatewayAddr:   "127.0.0.1:8788",
		token:         "publisher-token",
		callbackToken: "callback-token",
		siteKey:       "test",
		commit:        "abc1234",
		container:     "container-1",
		siteRoot:      filepath.Join(dir, "site"),
		buildScript:   "build.sh",
		workDir:       dir,
		stateFile:     filepath.Join(dir, "state", "state.json"),
		sourceInfo:    filepath.Join(dir, "source.json"),
		timeout:       10 * time.Second,
		cms:           target,
	}
	p := newPublisher(cfg, target, slog.New(slog.NewTextHandler(t.Output(), nil)))
	p.retryDelays = []time.Duration{time.Millisecond, time.Millisecond, time.Millisecond}
	return p, cms
}

// start runs the publisher's loop until the test ends or the returned function is called.
func start(t *testing.T, p *publisher) (stop func()) {
	t.Helper()
	ctx, cancel := context.WithCancel(context.Background())
	done := make(chan struct{})
	go func() {
		p.run(ctx)
		p.reports.Wait()
		close(done)
	}()
	stop = func() {
		cancel()
		<-done
	}
	t.Cleanup(stop)
	return sync.OnceFunc(stop)
}

func (p *publisher) stateOf(id int) string {
	r, _ := p.lookup(id)
	return r.State
}

func readFile(t *testing.T, path string) string {
	t.Helper()
	data, err := os.ReadFile(path)
	if err != nil {
		t.Fatal(err)
	}
	return string(data)
}

func readFileOrEmpty(path string) string {
	data, _ := os.ReadFile(path)
	return string(data)
}

func writeFile(t *testing.T, path, content string) {
	t.Helper()
	if err := os.WriteFile(path, []byte(content), 0o600); err != nil {
		t.Fatal(err)
	}
}

func cmsURIs(cms *fakeCMS) []string {
	uris := []string{}
	for _, request := range cms.received() {
		uris = append(uris, request.URI)
	}
	return uris
}
