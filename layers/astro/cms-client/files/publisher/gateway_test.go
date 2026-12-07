package main

import (
	"io"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"testing"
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
