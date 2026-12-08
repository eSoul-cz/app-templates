package main

// A minimal FastCGI client (responder role, one request per connection) for the CMS container, which speaks only FastCGI on
// its port 9000 (ADR-0010, Decision 3). Every request goes to Laravel's front controller; there is no NGINX in between.

import (
	"bufio"
	"bytes"
	"context"
	"encoding/binary"
	"errors"
	"fmt"
	"io"
	"net"
	"net/http"
	"net/textproto"
	"strconv"
	"strings"
	"time"
)

const (
	fcgiVersion      = 1
	fcgiBeginRequest = 1
	fcgiEndRequest   = 3
	fcgiParams       = 4
	fcgiStdin        = 5
	fcgiStdout       = 6
	fcgiStderr       = 7
	fcgiResponder    = 1
	fcgiRequestID    = 1

	// The export of 2000 pages was 7.9 MB in the proof of concept.
	fcgiMaxResponse = 256 << 20
)

type fcgiTarget struct {
	addr       string // cms:9000
	scriptFile string // /var/www/public/index.php
	docRoot    string // /var/www/public
	host       string // the HTTP host the application sees
	timeout    time.Duration
}

type fcgiResponse struct {
	status int
	header http.Header
	body   []byte
	stderr string
}

// do sends one HTTP request to PHP-FPM and returns the CGI response.
func (t fcgiTarget) do(ctx context.Context, method, uri string, header http.Header, body []byte) (*fcgiResponse, error) {
	if t.timeout > 0 {
		var cancel context.CancelFunc
		ctx, cancel = context.WithTimeout(ctx, t.timeout)
		defer cancel()
	}
	var dialer net.Dialer
	conn, err := dialer.DialContext(ctx, "tcp", t.addr)
	if err != nil {
		return nil, fmt.Errorf("fastcgi: %w", err)
	}
	defer conn.Close()
	if deadline, ok := ctx.Deadline(); ok {
		_ = conn.SetDeadline(deadline)
	}
	stop := context.AfterFunc(ctx, func() { _ = conn.SetDeadline(time.Unix(1, 0)) })
	defer stop()

	w := bufio.NewWriter(conn)
	// FCGI_BEGIN_REQUEST: role responder, flags 0 (the server closes the connection after the request).
	if err := writeRecord(w, fcgiBeginRequest, []byte{0, fcgiResponder, 0, 0, 0, 0, 0, 0}); err != nil {
		return nil, err
	}
	if err := writeStream(w, fcgiParams, encodeParams(t.params(method, uri, header, len(body), conn))); err != nil {
		return nil, err
	}
	if err := writeStream(w, fcgiStdin, body); err != nil {
		return nil, err
	}
	if err := w.Flush(); err != nil {
		return nil, fmt.Errorf("fastcgi: %w", err)
	}

	stdout, stderr, err := readResponse(bufio.NewReader(conn))
	if err != nil {
		return nil, err
	}
	response, err := parseCGI(stdout)
	if err != nil {
		return nil, err
	}
	response.stderr = stderr
	return response, nil
}

func (t fcgiTarget) params(method, uri string, header http.Header, length int, conn net.Conn) map[string]string {
	path, query, _ := strings.Cut(uri, "?")
	params := map[string]string{
		"GATEWAY_INTERFACE": "CGI/1.1",
		"SERVER_PROTOCOL":   "HTTP/1.1",
		"SERVER_SOFTWARE":   "publisher",
		"REQUEST_METHOD":    method,
		"REQUEST_URI":       uri,
		"QUERY_STRING":      query,
		"SCRIPT_FILENAME":   t.scriptFile,
		"SCRIPT_NAME":       "/index.php",
		"DOCUMENT_URI":      path,
		"DOCUMENT_ROOT":     t.docRoot,
		"SERVER_NAME":       t.host,
		"SERVER_PORT":       "80",
		"HTTP_HOST":         t.host,
		"REMOTE_ADDR":       hostOf(conn.LocalAddr()),
		"CONTENT_LENGTH":    strconv.Itoa(length),
	}
	if contentType := header.Get("Content-Type"); contentType != "" {
		params["CONTENT_TYPE"] = contentType
	}
	for name, values := range header {
		key := "HTTP_" + strings.ReplaceAll(strings.ToUpper(name), "-", "_")
		switch key {
		// The two have CGI variables of their own; HTTP_PROXY would set the proxy of the application's HTTP client
		// (httpoxy); HTTP_HOST is the configured host.
		case "HTTP_CONTENT_TYPE", "HTTP_CONTENT_LENGTH", "HTTP_PROXY", "HTTP_HOST":
			continue
		}
		params[key] = strings.Join(values, ", ")
	}
	return params
}

func hostOf(addr net.Addr) string {
	host, _, err := net.SplitHostPort(addr.String())
	if err != nil {
		return addr.String()
	}
	return host
}

func writeRecord(w io.Writer, recordType byte, content []byte) error {
	padding := (8 - len(content)%8) % 8
	header := []byte{fcgiVersion, recordType, 0, fcgiRequestID, byte(len(content) >> 8), byte(len(content)), byte(padding), 0}
	for _, part := range [][]byte{header, content, make([]byte, padding)} {
		if _, err := w.Write(part); err != nil {
			return fmt.Errorf("fastcgi: %w", err)
		}
	}
	return nil
}

// writeStream writes content as records of at most 65535 bytes, then the empty record that ends the stream.
func writeStream(w io.Writer, recordType byte, content []byte) error {
	for len(content) > 0 {
		chunk := content[:min(len(content), 65535)]
		if err := writeRecord(w, recordType, chunk); err != nil {
			return err
		}
		content = content[len(chunk):]
	}
	return writeRecord(w, recordType, nil)
}

func encodeParams(params map[string]string) []byte {
	var b bytes.Buffer
	length := func(n int) {
		if n < 128 {
			b.WriteByte(byte(n))
			return
		}
		_ = binary.Write(&b, binary.BigEndian, uint32(n)|1<<31)
	}
	for name, value := range params {
		length(len(name))
		length(len(value))
		b.WriteString(name)
		b.WriteString(value)
	}
	return b.Bytes()
}

func readResponse(r io.Reader) ([]byte, string, error) {
	var stdout, stderr bytes.Buffer
	header := make([]byte, 8)
	for {
		if _, err := io.ReadFull(r, header); err != nil {
			return nil, "", fmt.Errorf("fastcgi: the response ended early: %w", err)
		}
		length := int(binary.BigEndian.Uint16(header[4:6]))
		content := make([]byte, length+int(header[6]))
		if _, err := io.ReadFull(r, content); err != nil {
			return nil, "", fmt.Errorf("fastcgi: the response ended early: %w", err)
		}
		content = content[:length]
		switch header[1] {
		case fcgiStdout:
			if stdout.Len()+len(content) > fcgiMaxResponse {
				return nil, "", errors.New("fastcgi: the response is larger than 256 MiB")
			}
			stdout.Write(content)
		case fcgiStderr:
			if stderr.Len() < 64<<10 {
				stderr.Write(content)
			}
		case fcgiEndRequest:
			if len(content) >= 5 && content[4] != 0 {
				return nil, "", fmt.Errorf("fastcgi: the server refused the request (protocol status %d)", content[4])
			}
			return stdout.Bytes(), stderr.String(), nil
		}
	}
}

// parseCGI turns the CGI response (headers, a blank line, the body) into an HTTP status, headers and body.
func parseCGI(raw []byte) (*fcgiResponse, error) {
	reader := bufio.NewReader(bytes.NewReader(raw))
	mime, err := textproto.NewReader(reader).ReadMIMEHeader()
	if err != nil && !(errors.Is(err, io.EOF) && len(mime) > 0) {
		return nil, fmt.Errorf("fastcgi: the response has no CGI headers: %w", err)
	}
	header := http.Header(mime)
	status := http.StatusOK
	if value := header.Get("Status"); value != "" {
		code := 0
		if fields := strings.Fields(value); len(fields) > 0 {
			code, _ = strconv.Atoi(fields[0])
		}
		if code < 100 || code > 599 {
			return nil, fmt.Errorf("fastcgi: invalid Status header %q", value)
		}
		status = code
		header.Del("Status")
	}
	body, _ := io.ReadAll(reader)
	return &fcgiResponse{status: status, header: header, body: body}, nil
}
