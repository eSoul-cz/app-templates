package main

import (
	"sync"
	"syscall"
)

// The publisher is process 1 of its container, with no init process in front of it (an init process would hold the tokens in
// its own environment, readable by the build). It therefore reaps the orphans of builds itself, and it makes itself not
// dumpable (hide_linux.go): the build runs as the same user, and could otherwise read the publisher's environment and memory
// through /proc.

// children reaps the orphaned processes of builds when the publisher is process 1. It reaps only while no build runs, so it
// never takes the exit status of the build that os/exec waits for.
type children struct {
	mu       sync.Mutex
	reap     bool // the publisher is process 1
	building bool
}

func (c *children) buildStarted() {
	c.mu.Lock()
	c.building = true
	c.mu.Unlock()
}

func (c *children) buildEnded() {
	c.mu.Lock()
	c.building = false
	c.reapAll()
	c.mu.Unlock()
}

// childExited is called on SIGCHLD.
func (c *children) childExited() {
	c.mu.Lock()
	if !c.building {
		c.reapAll()
	}
	c.mu.Unlock()
}

func (c *children) reapAll() {
	for c.reap {
		pid, err := syscall.Wait4(-1, nil, syscall.WNOHANG, nil)
		if pid <= 0 || err != nil {
			return
		}
	}
}
