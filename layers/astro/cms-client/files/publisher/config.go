package main

import (
	"errors"
	"fmt"
	"net"
	"os"
	"path/filepath"
	"regexp"
	"time"
)

// config is the publisher's environment (README, "Publisher"). Paths are relative to the working directory, /app in the image.
type config struct {
	apiAddr       string // PUBLISHER_ADDR, the API on the project network
	gatewayAddr   string // GATEWAY_ADDR, the build's view of the CMS, inside the container only
	token         string // PUBLISHER_TOKEN, the CMS's bearer to the API
	callbackToken string // CMS_CALLBACK_TOKEN, the publisher's bearer to the CMS's callback
	siteKey       string // SITE_KEY, logged with every line
	commit        string // the image's commit, first 7 hex (GIT_COMMIT of the image build), or "dev"
	buildScript   string // PUBLISHER_BUILD_SCRIPT, run as `sh <script> <release id>` in workDir
	workDir       string
	stateFile     string // PUBLISHER_STATE
	sourceInfo    string // the export the last build used (src/lib/cms/client.ts writes it)
	mediaRoot     string // CMS_PUBLIC_MEDIA, the CMS's public media, mounted read-only
	siteRoot      string // PUBLISHER_SITE_ROOT, the release layout the build installs into (as scripts/publish-build.sh)
	timeout       time.Duration
	buildOnStart  bool
	container     string // the container's hostname, its id in Docker: a deploy creates a new one, a restart keeps it
	// Incremental builds (PUBLISHER_INCREMENTAL=1) and their guards: a forced build every forceInterval, a comparison of the
	// live release with a forced build every compareInterval.
	incremental     bool
	forceInterval   time.Duration
	compareInterval time.Duration
	cms             fcgiTarget
}

var commitPattern = regexp.MustCompile(`^[0-9a-f]{7,40}$`)

func loadConfig(getenv func(string) string, workDir string) (config, error) {
	get := func(key, fallback string) string {
		if value := getenv(key); value != "" {
			return value
		}
		return fallback
	}

	var problems []error
	require := func(key string) string {
		value := getenv(key)
		if value == "" {
			problems = append(problems, fmt.Errorf("%s is required", key))
		}
		return value
	}

	cfg := config{
		apiAddr:       get("PUBLISHER_ADDR", ":8787"),
		gatewayAddr:   get("GATEWAY_ADDR", "127.0.0.1:8788"),
		token:         require("PUBLISHER_TOKEN"),
		callbackToken: require("CMS_CALLBACK_TOKEN"),
		siteKey:       get("SITE_KEY", "site"),
		buildScript:   get("PUBLISHER_BUILD_SCRIPT", "scripts/publish-build.sh"),
		workDir:       workDir,
		stateFile:     under(workDir, get("PUBLISHER_STATE", "node_modules/.astro/publisher/state.json")),
		sourceInfo:    filepath.Join(under(workDir, get("CMS_CACHE_DIR", "node_modules/.astro/cms")), "source.json"),
		mediaRoot:     get("CMS_PUBLIC_MEDIA", "/cms-public"),
		siteRoot:      get("PUBLISHER_SITE_ROOT", "/site"),
		buildOnStart:  get("PUBLISHER_BUILD_ON_START", "1") == "1",
		incremental:   getenv("PUBLISHER_INCREMENTAL") == "1",
		cms: fcgiTarget{
			addr:       get("CMS_FASTCGI", "cms:9000"),
			scriptFile: get("CMS_SCRIPT_FILENAME", "/var/www/public/index.php"),
			docRoot:    get("CMS_DOCUMENT_ROOT", "/var/www/public"),
			host:       get("CMS_HOST", "cms"),
			timeout:    2 * time.Minute,
		},
	}
	// The export of the build: the CMS's API key is read by the build itself, the publisher only passes it on.
	require("CMS_API_TOKEN")

	switch commit := get("PUBLISHER_COMMIT", "dev"); {
	case commit == "dev":
		cfg.commit = commit
	case commitPattern.MatchString(commit):
		cfg.commit = commit[:7]
	default:
		problems = append(problems, fmt.Errorf("PUBLISHER_COMMIT=%q is not a git commit (7 to 40 lowercase hex)", commit))
	}

	duration := func(key, fallback string) time.Duration {
		value, err := time.ParseDuration(get(key, fallback))
		if err != nil || value <= 0 {
			problems = append(problems, fmt.Errorf("%s=%q is not a positive duration (e.g. %s)", key, getenv(key), fallback))
		}
		return value
	}
	cfg.container, _ = os.Hostname()
	cfg.timeout = duration("PUBLISHER_BUILD_TIMEOUT", "10m")
	cfg.forceInterval = duration("PUBLISHER_FORCE_INTERVAL", "24h")
	cfg.compareInterval = duration("PUBLISHER_COMPARE_INTERVAL", "168h")

	if _, _, err := net.SplitHostPort(cfg.gatewayAddr); err != nil {
		problems = append(problems, fmt.Errorf("GATEWAY_ADDR=%q is not host:port", cfg.gatewayAddr))
	}

	return cfg, errors.Join(problems...)
}

// under resolves a path of the environment against the working directory, as the build does; an absolute path stays.
func under(workDir, path string) string {
	if filepath.IsAbs(path) {
		return path
	}
	return filepath.Join(workDir, path)
}

// cmsAPIURL is the CMS_API_URL of the build: the gateway, which forwards /cms-api/ to the CMS over FastCGI.
func (c config) cmsAPIURL() string {
	host, port, _ := net.SplitHostPort(c.gatewayAddr)
	if host == "" || host == "0.0.0.0" || host == "::" {
		host = "127.0.0.1"
	}
	return "http://" + net.JoinHostPort(host, port) + "/cms-api/v1"
}
