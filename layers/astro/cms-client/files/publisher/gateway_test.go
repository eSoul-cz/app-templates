package main

import (
	"context"
	"io"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"testing"
	"time"
)

func TestTheGatewayForwardsReadsOfTheAPIToTheCMS(t *testing.T) {
	cms, target := startCMS(t)
	server := httptest.NewServer(gateway(target, t.TempDir()))
	t.Cleanup(server.Close)

	request, _ := http.NewRequest("GET", server.URL+"/cms-api/v1/export?x=1", nil)
	request.Header.Set("Authorization", "Bearer export-token")
	response, err := http.DefaultClient.Do(request)
	if err != nil {
		t.Fatal(err)
	}
	body, _ := io.ReadAll(response.Body)
	_ = response.Body.Close()

	if response.StatusCode != http.StatusOK || string(body) != cms.export || response.Header.Get("X-Seen-Host") != "cms.test" {
		t.Errorf("%d %q host %q", response.StatusCode, body, response.Header.Get("X-Seen-Host"))
	}
	if got := cms.received()[0]; got.URI != "/cms-api/v1/export?x=1" || got.Authorization != "Bearer export-token" {
		t.Errorf("the CMS got %+v", got)
	}

	for _, method := range []string{"POST", "PUT", "DELETE"} {
		request, _ := http.NewRequest(method, server.URL+"/cms-api/v1/publishes/1/status", nil)
		response, err := http.DefaultClient.Do(request)
		if err != nil {
			t.Fatal(err)
		}
		_ = response.Body.Close()
		if response.StatusCode != http.StatusMethodNotAllowed {
			t.Errorf("%s: %d", method, response.StatusCode)
		}
	}
	if len(cms.received()) != 1 {
		t.Errorf("the gateway let a write through: %v", cms.received())
	}
}

// stubCMS answers every request with one response and keeps the headers of the last request.
type stubCMS struct {
	response fcgiResponse
	header   http.Header
}

func (s *stubCMS) do(_ context.Context, _, _ string, header http.Header, _ []byte) (*fcgiResponse, error) {
	s.header = header
	response := s.response
	return &response, nil
}

func TestTheGatewayForwardsNoHeaderOfOneConnection(t *testing.T) {
	cms := &stubCMS{response: fcgiResponse{status: http.StatusOK, header: http.Header{
		"Connection":     {"X-Upstream-Hop"},
		"X-Upstream-Hop": {"cms"},
		"Keep-Alive":     {"timeout=5"},
		"Content-Type":   {"application/json"},
	}, body: []byte("{}")}}
	server := httptest.NewServer(gateway(cms, t.TempDir()))
	t.Cleanup(server.Close)

	request, _ := http.NewRequest("GET", server.URL+"/cms-api/v1/export", nil)
	request.Header.Set("Connection", "X-Hop")
	request.Header.Set("X-Hop", "local")
	request.Header.Set("Proxy-Authorization", "Basic secret")
	request.Header.Set("Authorization", "Bearer export-token")
	response, err := http.DefaultClient.Do(request)
	if err != nil {
		t.Fatal(err)
	}
	_ = response.Body.Close()

	for _, name := range []string{"Connection", "X-Hop", "Proxy-Authorization"} {
		if cms.header.Get(name) != "" {
			t.Errorf("the CMS got %s: %q", name, cms.header.Get(name))
		}
	}
	if cms.header.Get("Authorization") != "Bearer export-token" {
		t.Errorf("the CMS got Authorization %q", cms.header.Get("Authorization"))
	}
	for _, name := range []string{"X-Upstream-Hop", "Keep-Alive"} {
		if response.Header.Get(name) != "" {
			t.Errorf("the build got %s: %q", name, response.Header.Get(name))
		}
	}
	if response.Header.Get("Content-Type") != "application/json" {
		t.Errorf("the build got Content-Type %q", response.Header.Get("Content-Type"))
	}
}

func TestTheGatewayServesOnlyThePublicMediaFiles(t *testing.T) {
	_, target := startCMS(t)
	parent := t.TempDir()
	media := filepath.Join(parent, "cms-public")
	for path, content := range map[string]string{
		"cms-public/43afcbd55d743fb5511a.png": "png bytes",
		"cms-public/.hidden.png":              "hidden",
		"cms-public/folder.d/x.png":           "nested",
		"secret.txt":                          "outside",
	} {
		full := filepath.Join(parent, path)
		_ = os.MkdirAll(filepath.Dir(full), 0o700)
		if err := os.WriteFile(full, []byte(content), 0o600); err != nil {
			t.Fatal(err)
		}
	}
	server := httptest.NewServer(gateway(target, media))
	t.Cleanup(server.Close)
	client := &http.Client{CheckRedirect: func(*http.Request, []*http.Request) error { return http.ErrUseLastResponse }}

	response, err := client.Head(server.URL + "/_cms/43afcbd55d743fb5511a.png")
	if err != nil {
		t.Fatal(err)
	}
	if response.StatusCode != http.StatusOK || response.ContentLength != 9 {
		t.Errorf("media HEAD: %d, %d bytes", response.StatusCode, response.ContentLength)
	}

	for _, path := range []string{"/_cms/.hidden.png", "/_cms/folder.d", "/_cms/folder.d/x.png", "/_cms/../secret.txt", "/_cms/%2e%2e%2fsecret.txt", "/_cms/missing.png", "/_cms/"} {
		response, err := client.Get(server.URL + path)
		if err != nil {
			t.Fatal(err)
		}
		_ = response.Body.Close()
		if response.StatusCode == http.StatusOK {
			t.Errorf("%s was served", path)
		}
	}
}

// The CMS touches every file it exports, so the mtime moves on each publish. The answer for a media file depends on its
// name only: a cache of the build revalidates it (If-None-Match, If-Modified-Since as Astro sends them) with a 304.
func TestTheGatewayLetsTheBuildCacheMediaWhateverTheirMtime(t *testing.T) {
	_, target := startCMS(t)
	media := t.TempDir()
	file := filepath.Join(media, "43afcbd55d743fb5511a.png")
	if err := os.WriteFile(file, []byte("png bytes"), 0o600); err != nil {
		t.Fatal(err)
	}
	server := httptest.NewServer(gateway(target, media))
	t.Cleanup(server.Close)
	url := server.URL + "/_cms/43afcbd55d743fb5511a.png"

	first, err := http.Get(url)
	if err != nil {
		t.Fatal(err)
	}
	_ = first.Body.Close()
	etag := first.Header.Get("ETag")
	if first.StatusCode != http.StatusOK || etag != `"43afcbd55d743fb5511a.png"` || first.Header.Get("Last-Modified") != "" ||
		first.Header.Get("Cache-Control") != "public, max-age=31536000, immutable" {
		t.Fatalf("%d %v", first.StatusCode, first.Header)
	}

	touched := time.Now().Add(time.Hour)
	if err := os.Chtimes(file, touched, touched); err != nil {
		t.Fatal(err)
	}
	request, _ := http.NewRequest("GET", url, nil)
	request.Header.Set("If-None-Match", etag)
	request.Header.Set("If-Modified-Since", time.Now().Add(-time.Hour).UTC().Format(http.TimeFormat))
	again, err := http.DefaultClient.Do(request)
	if err != nil {
		t.Fatal(err)
	}
	body, _ := io.ReadAll(again.Body)
	_ = again.Body.Close()
	if again.StatusCode != http.StatusNotModified || len(body) != 0 || again.Header.Get("Cache-Control") == "" {
		t.Errorf("revalidation after a touch: %d, %d bytes, %v", again.StatusCode, len(body), again.Header)
	}
}
