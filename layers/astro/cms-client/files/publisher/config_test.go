package main

import (
	"strings"
	"testing"
)

func envOf(values map[string]string) func(string) string {
	return func(key string) string { return values[key] }
}

func TestTheConfigurationNeedsTheThreeTokens(t *testing.T) {
	_, err := loadConfig(envOf(nil), "/app")
	if err == nil {
		t.Fatal("no error")
	}
	for _, key := range []string{"PUBLISHER_TOKEN", "CMS_CALLBACK_TOKEN", "CMS_API_TOKEN"} {
		if !strings.Contains(err.Error(), key) {
			t.Errorf("%q does not name %s", err, key)
		}
	}
}

func TestTheConfigurationDefaultsMatchTheContainer(t *testing.T) {
	cfg, err := loadConfig(envOf(map[string]string{
		"PUBLISHER_TOKEN": "a", "CMS_CALLBACK_TOKEN": "b", "CMS_API_TOKEN": "c",
		"PUBLISHER_COMMIT": "0123456789abcdef0123456789abcdef01234567",
	}), "/app")
	if err != nil {
		t.Fatal(err)
	}
	checks := map[string][2]string{
		"commit":     {cfg.commit, "0123456"},
		"state":      {cfg.stateFile, "/app/node_modules/.astro/publisher/state.json"},
		"sourceInfo": {cfg.sourceInfo, "/app/node_modules/.astro/cms/source.json"},
		"api url":    {cfg.cmsAPIURL(), "http://127.0.0.1:8788/cms-api/v1"},
		"fastcgi":    {cfg.cms.addr, "cms:9000"},
		"timeout":    {cfg.timeout.String(), "10m0s"},
	}
	for name, pair := range checks {
		if pair[0] != pair[1] {
			t.Errorf("%s = %q, want %q", name, pair[0], pair[1])
		}
	}
	if !cfg.buildOnStart {
		t.Error("the build at start is off")
	}
}

func TestAbsolutePathsOfTheEnvironmentStayAbsolute(t *testing.T) {
	cfg, err := loadConfig(envOf(map[string]string{
		"PUBLISHER_TOKEN": "a", "CMS_CALLBACK_TOKEN": "b", "CMS_API_TOKEN": "c",
		"CMS_CACHE_DIR": "/var/cache/cms", "PUBLISHER_STATE": "/var/lib/publisher/state.json",
	}), "/app")
	if err != nil {
		t.Fatal(err)
	}
	if cfg.sourceInfo != "/var/cache/cms/source.json" || cfg.stateFile != "/var/lib/publisher/state.json" {
		t.Errorf("%q %q", cfg.sourceInfo, cfg.stateFile)
	}
}

func TestAnInvalidCommitOrTimeoutIsRefused(t *testing.T) {
	for key, value := range map[string]string{"PUBLISHER_COMMIT": "main", "PUBLISHER_BUILD_TIMEOUT": "ten minutes", "GATEWAY_ADDR": "8788"} {
		_, err := loadConfig(envOf(map[string]string{"PUBLISHER_TOKEN": "a", "CMS_CALLBACK_TOKEN": "b", "CMS_API_TOKEN": "c", key: value}), "/app")
		if err == nil || !strings.Contains(err.Error(), key) {
			t.Errorf("%s=%q: %v", key, value, err)
		}
	}
}
