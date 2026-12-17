// The publisher of a CMS site (ADR-0010): process 1 of the publisher container. It idles until the CMS triggers a publish,
// then spawns the Node/Astro build (scripts/publish-build.sh) and reports the result back to the CMS. No Node process runs
// while it waits.
//
// Listeners:
//   - PUBLISHER_ADDR (:8787), on the project network: the publisher API (api.go).
//   - GATEWAY_ADDR (127.0.0.1:8788), inside the container only: the build's CMS_API_URL (gateway.go).
//
// `publisher health` is the image's health check. The publisher is process 1 of its container (process.go).
package main

import (
	"context"
	"errors"
	"log/slog"
	"net"
	"net/http"
	"os"
	"os/signal"
	"syscall"
	"time"
)

func main() {
	if len(os.Args) > 1 && os.Args[1] == "health" {
		os.Exit(health(os.Getenv("PUBLISHER_ADDR")))
	}

	log := slog.New(slog.NewJSONHandler(os.Stdout, nil))
	workDir, err := os.Getwd()
	if err != nil {
		log.Error("no working directory", "error", err.Error())
		os.Exit(1)
	}
	cfg, err := loadConfig(os.Getenv, workDir)
	if err != nil {
		log.Error("invalid configuration", "error", err.Error())
		os.Exit(2)
	}
	log = log.With("site", cfg.siteKey)
	if err := hideFromBuild(); err != nil {
		log.Error("cannot hide the publisher from the build", "error", err.Error())
		os.Exit(1)
	}

	p := newPublisher(cfg, cfg.cms, log)
	if os.Getpid() == 1 {
		p.children.reap = true
		exited := make(chan os.Signal, 1)
		signal.Notify(exited, syscall.SIGCHLD)
		go func() {
			for range exited {
				p.children.childExited()
			}
		}()
	}
	if err := p.restore(); err != nil {
		log.Error("cannot read the state; starting without it", "error", err.Error())
	}

	ctx, stop := signal.NotifyContext(context.Background(), syscall.SIGTERM, syscall.SIGINT)
	defer stop()

	servers := []*http.Server{
		{Addr: cfg.apiAddr, Handler: p.api(), ReadHeaderTimeout: 5 * time.Second, ReadTimeout: 30 * time.Second},
		{Addr: cfg.gatewayAddr, Handler: gateway(cfg.cms, cfg.mediaRoot), ReadHeaderTimeout: 5 * time.Second},
	}
	for _, server := range servers {
		listener, err := net.Listen("tcp", server.Addr)
		if err != nil {
			log.Error("cannot listen", "addr", server.Addr, "error", err.Error())
			os.Exit(1)
		}
		go func() {
			if err := server.Serve(listener); err != nil && !errors.Is(err, http.ErrServerClosed) {
				log.Error("listener stopped", "addr", server.Addr, "error", err.Error())
				stop()
			}
		}()
	}
	log.Info("listening", "api", cfg.apiAddr, "gateway", cfg.gatewayAddr, "commit", cfg.commit)

	p.run(ctx)

	shutdown, cancel := context.WithTimeout(context.Background(), 5*time.Second)
	defer cancel()
	for _, server := range servers {
		_ = server.Shutdown(shutdown)
	}
	// Reports of builds that just finished still go out, within the same deadline: the whole stop stays inside Docker's
	// 10 s grace period.
	reported := make(chan struct{})
	go func() {
		p.reports.Wait()
		close(reported)
	}()
	select {
	case <-reported:
	case <-shutdown.Done():
		log.Warn("stopping before every report reached the CMS; Refresh status in the CMS asks the publisher")
	}
	log.Info("stopped")
}

// health asks the API's /healthz (on the loopback when the API listens on every address), for the image's HEALTHCHECK.
func health(addr string) int {
	if addr == "" {
		addr = ":8787"
	}
	host, port, err := net.SplitHostPort(addr)
	if err != nil {
		return 1
	}
	if host == "" || host == "0.0.0.0" || host == "::" {
		host = "127.0.0.1"
	}
	client := http.Client{Timeout: 3 * time.Second}
	response, err := client.Get("http://" + net.JoinHostPort(host, port) + "/healthz")
	if err != nil {
		return 1
	}
	_ = response.Body.Close()
	if response.StatusCode != http.StatusOK {
		return 1
	}
	return 0
}
