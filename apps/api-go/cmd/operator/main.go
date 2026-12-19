// The operator runs on the Docker host. The API has no access to Docker.
package main

import (
	"errors"
	"flag"
	"fmt"
	"os"
	"path/filepath"
)

func main() {
	if err := run(os.Args[1:]); err != nil {
		fmt.Fprintln(os.Stderr, err)
		os.Exit(1)
	}
}
func run(args []string) error {
	usage := errors.New("usage: casino setup|plan|verify|check|update|auto-update|backup|resume|status|agent [--root DIR] [--version TAG] [--bundle DIR]")
	if len(args) == 0 {
		return usage
	}
	action := args[0]
	if action == "create" && len(args) == 5 {
		return create(args[1], args[2], args[3], args[4])
	}
	f := flag.NewFlagSet("casino", flag.ContinueOnError)
	root := f.String("root", "/srv/casino", "private operator directory")
	tag := f.String("version", "", "exact Go release tag")
	dir := f.String("bundle", "", "offline signed release metadata directory")
	if f.Parse(args[1:]) != nil || f.NArg() != 0 {
		return usage
	}
	if action == "verify" {
		b, err := fetch(*tag, *dir)
		if err != nil {
			return err
		}
		fmt.Println("verified", b.Version, b.Revision)
		return nil
	}
	path, err := filepath.Abs(*root)
	if err != nil {
		return err
	}
	o := &operator{root: path}
	lock, err := o.lock()
	if err != nil {
		return err
	}
	defer lock.Close()
	if err = o.load(); err != nil {
		return err
	}
	current := o.current.Version
	if current == "" && action != "plan" && action != "setup" && action != "resume" {
		return errors.New("no verified installation")
	}
	switch action {
	case "status":
		fmt.Println("installed", current)
		if _, err = os.Stat(o.path("pending.json")); err == nil {
			return errors.New("incomplete deployment")
		}
		return o.invoke(o.current.manifest, nil, os.Stdout, "", "ps", "--services", "--status", "running")
	case "backup":
		if _, err = os.Stat(o.path("pending.json")); !os.IsNotExist(err) {
			return errors.New("inspect pending deployment before backup")
		}
		if err = o.stop(o.current.manifest); err != nil {
			return err
		}
		return errors.Join(o.backup(o.current.manifest), o.start(o.current.manifest))
	case "resume":
		b, err := o.readBundle("pending.json")
		if err != nil {
			return err
		}
		return o.apply(b, current == "", true)
	case "agent":
		return o.serve()
	case "auto-update", "check":
		if *tag != "" || *dir != "" {
			return usage
		}
		*tag, err = latest()
		if err != nil {
			return err
		}
		if !newer(*tag, current) {
			fmt.Println("no newer stable release")
			return nil
		}
	case "setup", "update", "plan":
		if *tag == "" {
			return usage
		}
	default:
		return usage
	}
	b, err := fetch(*tag, *dir)
	if err != nil {
		return err
	}
	if action == "plan" {
		if current != "" && !b.upgrade(current) {
			return rejected
		}
		if err = o.run(b.manifest, "config", "--quiet"); err != nil {
			return err
		}
		fmt.Println("verified release and compose configuration", b.Version)
		return nil
	}
	if action == "check" {
		if !b.upgrade(current) {
			return errors.New("incompatible release")
		}
		fmt.Println("verified upgrade", b.Version)
		return nil
	}
	if err = o.apply(b, action == "setup", false); err != nil {
		return err
	}
	fmt.Println("installed", b.Version)
	return nil
}
