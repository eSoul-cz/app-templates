package main

import "syscall"

// hideFromBuild makes the publisher not dumpable: /proc/<pid>/environ, mem and the like then belong to root, and a process of
// the same user (the build) can neither read them nor attach to the publisher.
func hideFromBuild() error {
	_, _, errno := syscall.RawSyscall(syscall.SYS_PRCTL, syscall.PR_SET_DUMPABLE, 0, 0)
	if errno != 0 {
		return errno
	}
	return nil
}
