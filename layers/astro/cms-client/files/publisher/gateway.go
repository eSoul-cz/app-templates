package main

import (
	"net/http"
	"os"
	"path/filepath"
	"regexp"
	"strings"
)

// The gateway is the build's CMS_API_URL, on 127.0.0.1 inside the container (ADR-0010, Decision 3). It forwards reads of
// /cms-api/ to the CMS over FastCGI and serves /_cms/ (the build's HEAD checks of the media) from the CMS's public media
// directory. It only reads: the build has nothing to write to the CMS.
func gateway(cms cmsClient, mediaRoot string) http.Handler {
	mux := http.NewServeMux()
	mux.HandleFunc("GET /cms-api/", func(w http.ResponseWriter, r *http.Request) {
		header := withoutHopByHop(r.Header)
		// The body goes to the build as the CMS sent it: an encoding asked for by the build would only be passed through.
		header.Del("Accept-Encoding")
		response, err := cms.do(r.Context(), r.Method, r.URL.RequestURI(), header, nil)
		if err != nil {
			http.Error(w, "The CMS is not reachable: "+err.Error(), http.StatusBadGateway)
			return
		}
		for name, values := range withoutHopByHop(response.header) {
			w.Header()[name] = values
		}
		w.WriteHeader(response.status)
		_, _ = w.Write(response.body)
	})
	mux.HandleFunc("GET /_cms/{name}", func(w http.ResponseWriter, r *http.Request) {
		name := r.PathValue("name")
		if !mediaName.MatchString(name) {
			http.NotFound(w, r)
			return
		}
		file, err := os.Open(filepath.Join(mediaRoot, name))
		if err != nil {
			http.NotFound(w, r)
			return
		}
		defer file.Close()
		info, err := file.Stat()
		if err != nil || !info.Mode().IsRegular() {
			http.NotFound(w, r)
			return
		}
		http.ServeContent(w, r, name, info.ModTime(), file)
	})
	return mux
}

// The headers of one connection (RFC 9110, 7.6.1): the fixed ones and every header that `Connection` names. A proxy
// forwards none of them, in either direction.
var hopByHop = []string{"Connection", "Keep-Alive", "Proxy-Connection", "Proxy-Authenticate", "Proxy-Authorization", "Te", "Trailer", "Transfer-Encoding", "Upgrade"}

// withoutHopByHop returns a copy of header without the headers of one connection.
func withoutHopByHop(header http.Header) http.Header {
	forwarded := header.Clone()
	for _, value := range header.Values("Connection") {
		for _, name := range strings.Split(value, ",") {
			if name = strings.TrimSpace(name); name != "" {
				forwarded.Del(name)
			}
		}
	}
	for _, name := range hopByHop {
		forwarded.Del(name)
	}
	return forwarded
}

// The names of the public media are content addressed and flat: `<20 hex>.<extension>`.
var mediaName = regexp.MustCompile(`^[A-Za-z0-9][A-Za-z0-9_-]*\.[a-z0-9]{1,5}$`)
