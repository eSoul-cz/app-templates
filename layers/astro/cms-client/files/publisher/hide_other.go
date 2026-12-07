//go:build !linux

package main

// hideFromBuild has nothing to do outside Linux, where the publisher only runs in tests.
func hideFromBuild() error { return nil }
