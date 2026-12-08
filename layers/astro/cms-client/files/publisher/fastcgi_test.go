package main

import (
	"bytes"
	"context"
	"io"
	"net"
	"net/http"
	"net/http/fcgi"
	"strconv"
	"strings"
	"testing"
	"time"
)

func TestTheFastCGIClientCarriesLargeRequestsAndResponses(t *testing.T) {
	listener, err := net.Listen("tcp", "127.0.0.1:0")
	if err != nil {
		t.Fatal(err)
	}
	t.Cleanup(func() { _ = listener.Close() })
	seen := make(chan *http.Request, 1)
	go func() {
		_ = fcgi.Serve(listener, http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
			body, _ := io.ReadAll(r.Body)
			seen <- r
			w.Header().Set("X-Echo-Length", strconv.FormatInt(r.ContentLength, 10))
			w.WriteHeader(http.StatusCreated)
			_, _ = w.Write(bytes.Repeat(body, 3))
		}))
	}()

	target := fcgiTarget{addr: listener.Addr().String(), scriptFile: "/var/www/public/index.php", docRoot: "/var/www/public", host: "admin.example.test", timeout: 5 * time.Second}
	body := bytes.Repeat([]byte("0123456789"), 10_000) // over one record of 65535 bytes
	header := http.Header{
		"Content-Type":  {"application/json"},
		"Authorization": {"Bearer " + strings.Repeat("t", 300)}, // a parameter longer than 127 bytes
		"Proxy":         {"http://attacker.test"},
		"Host":          {"other.test"},
	}
	response, err := target.do(context.Background(), "POST", "/cms-api/v1/publishes/3/status?a=b", header, body)
	if err != nil {
		t.Fatal(err)
	}

	if response.status != http.StatusCreated || response.header.Get("X-Echo-Length") != "100000" || !bytes.Equal(response.body, bytes.Repeat(body, 3)) {
		t.Errorf("response %d, %q, %d bytes", response.status, response.header.Get("X-Echo-Length"), len(response.body))
	}
	r := <-seen
	if r.Method != "POST" || r.URL.RequestURI() != "/cms-api/v1/publishes/3/status?a=b" || r.Host != "admin.example.test" {
		t.Errorf("request %s %s host %s", r.Method, r.URL.RequestURI(), r.Host)
	}
	if r.Header.Get("Authorization") != header.Get("Authorization") || r.Header.Get("Content-Type") != "application/json" {
		t.Errorf("headers %v", r.Header)
	}
	if r.Header.Get("Proxy") != "" {
		t.Error("the Proxy header reached the application (httpoxy)")
	}
}

func TestTheFastCGIClientGivesUpOnAnUnreachableCMS(t *testing.T) {
	listener, err := net.Listen("tcp", "127.0.0.1:0")
	if err != nil {
		t.Fatal(err)
	}
	addr := listener.Addr().String()
	_ = listener.Close()

	target := fcgiTarget{addr: addr, timeout: time.Second}
	if _, err := target.do(context.Background(), "GET", "/cms-api/v1/export", http.Header{}, nil); err == nil {
		t.Fatal("no error")
	}
}

func TestAMalformedCGIResponseIsAnError(t *testing.T) {
	// A status of white space only, also of Unicode white space that the MIME parser keeps (U+00A0), has no code.
	for _, raw := range []string{"Status: abc\r\n\r\nbody", "Status: \u00a0\r\n\r\nbody", "no headers at all"} {
		if _, err := parseCGI([]byte(raw)); err == nil {
			t.Errorf("%q parsed", raw)
		}
	}
	response, err := parseCGI([]byte("Status: 404 Not Found\r\nContent-Type: text/plain\r\n\r\nmissing"))
	if err != nil || response.status != 404 || string(response.body) != "missing" || response.header.Get("Status") != "" {
		t.Errorf("%+v %v", response, err)
	}
}
