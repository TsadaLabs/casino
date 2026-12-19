package main

import (
	"bytes"
	"crypto"
	"crypto/rsa"
	"crypto/sha256"
	"crypto/x509"
	_ "embed"
	"encoding/json"
	"encoding/pem"
	"errors"
	"fmt"
	"io"
	"net/http"
	"open-casino/api-go/internal/version"
	"os"
	"path/filepath"
	"regexp"
	"strings"
	"time"
)

//go:embed release-public.pem
var publicKey []byte

//go:embed go-candidate.yaml
var template []byte

const (
	first        = "v0.3.0-rc.1"
	composeFile  = "go-candidate.yaml"
	manifestFile = "go-release.json"
	registry     = "ghcr.io/tsadalabs/tsada-go-"
	releases     = "https://github.com/TsadaLabs/casino/releases/"
)

var (
	names    = []string{"api", "frontend", "admin"}
	semver   = version.Pattern
	newer    = version.Newer
	revision = regexp.MustCompile(`^[0-9a-f]{40}$`)
	digest   = regexp.MustCompile(`^sha256:[0-9a-f]{64}$`)
	rejected = errors.New("release verification failed")
	client   = &http.Client{Timeout: 30 * time.Second, CheckRedirect: func(req *http.Request, via []*http.Request) error {
		if req.URL.Scheme != "https" || len(via) > 4 {
			return rejected
		}
		return nil
	}}
)

type manifest struct {
	Format       string            `json:"format"`
	Version      string            `json:"version"`
	Revision     string            `json:"revision"`
	Installation string            `json:"installation"`
	Minimum      string            `json:"minimum,omitempty"`
	Images       map[string]string `json:"images"`
	Compose      map[string]string `json:"compose"`
}
type bundle struct {
	Raw, Signature []byte
	manifest       `json:"-"`
}

func hash(raw []byte) string { return fmt.Sprintf("%x", sha256.Sum256(raw)) }
func (m manifest) validate(tag string) error {
	if m.Version != tag || !semver.MatchString(tag) || newer(first, tag) || !revision.MatchString(m.Revision) || len(m.Images) != 3 || len(m.Compose) != 1 || m.Compose[composeFile] != hash(template) {
		return rejected
	}
	if m.Format == "casino-go-rc-1" {
		if m.Installation != "fresh-only" || m.Minimum != "" || !strings.HasPrefix(tag, "v0.3.0-rc.") {
			return rejected
		}
	} else if m.Format != "casino-go-2" || m.Installation != "go-only" || !newer(tag, m.Minimum) || newer(first, m.Minimum) {
		return rejected
	}
	for _, n := range names {
		d, ok := strings.CutPrefix(m.Images[n], registry+n+"@")
		if !ok || !digest.MatchString(d) {
			return rejected
		}
	}
	return nil
}
func (m manifest) upgrade(current string) bool {
	return m.Installation == "go-only" && newer(m.Version, current) && !newer(m.Minimum, current)
}
func (b *bundle) verify(tag string) error {
	block, _ := pem.Decode(publicKey)
	if block == nil {
		return rejected
	}
	pub, err := x509.ParsePKIXPublicKey(block.Bytes)
	key, ok := pub.(*rsa.PublicKey)
	sum := sha256.Sum256(b.Raw)
	if err != nil || !ok || rsa.VerifyPKCS1v15(key, crypto.SHA256, sum[:], b.Signature) != nil {
		return rejected
	}
	dec := json.NewDecoder(bytes.NewReader(b.Raw))
	dec.DisallowUnknownFields()
	var m manifest
	if dec.Decode(&m) != nil || dec.Decode(new(any)) != io.EOF {
		return rejected
	}
	if tag == "" {
		tag = m.Version
	}
	if err = m.validate(tag); err != nil {
		return err
	}
	b.manifest = m
	return nil
}
func download(url string) ([]byte, error) {
	r, err := client.Get(url)
	if err != nil {
		return nil, errors.New("release download failed")
	}
	defer r.Body.Close()
	if r.StatusCode != 200 {
		return nil, fmt.Errorf("release download returned HTTP %d", r.StatusCode)
	}
	raw, err := io.ReadAll(io.LimitReader(r.Body, 65537))
	if err != nil || len(raw) > 65536 {
		return nil, rejected
	}
	return raw, nil
}
func latest() (string, error) {
	raw, err := download("https://api.github.com/repos/TsadaLabs/casino/releases/latest")
	if err != nil {
		return "", err
	}
	var info struct {
		Tag               string `json:"tag_name"`
		Prerelease, Draft bool
	}
	if json.Unmarshal(raw, &info) != nil || !semver.MatchString(info.Tag) || info.Prerelease || info.Draft || strings.Contains(info.Tag, "-") {
		return "", rejected
	}
	return info.Tag, nil
}
func fetch(tag, dir string) (b bundle, err error) {
	if !semver.MatchString(tag) || newer(first, tag) {
		return b, rejected
	}
	get := func(name string) ([]byte, error) {
		if dir != "" {
			return os.ReadFile(filepath.Join(dir, name))
		}
		return download(releases + "download/" + tag + "/" + name)
	}
	if b.Raw, err = get(manifestFile); err != nil {
		return b, err
	}
	if b.Signature, err = get(manifestFile + ".sig"); err != nil {
		return b, err
	}
	if err = b.verify(tag); err != nil {
		return b, err
	}
	data, err := get(composeFile)
	if err != nil || !bytes.Equal(data, template) {
		return b, rejected
	}
	return b, nil
}
func create(tag, rev, source, out string) error {
	m := manifest{"casino-go-2", tag, rev, "go-only", first, map[string]string{}, map[string]string{composeFile: hash(template)}}
	for _, n := range names {
		data, err := os.ReadFile(filepath.Join(source, n))
		if err != nil {
			return err
		}
		m.Images[n] = registry + n + "@" + strings.TrimSpace(string(data))
	}
	if err := m.validate(tag); err != nil {
		return err
	}
	raw, err := json.MarshalIndent(m, "", "  ")
	if err != nil {
		return err
	}
	if err = os.MkdirAll(out, 0755); err != nil {
		return err
	}
	if err = os.WriteFile(filepath.Join(out, composeFile), template, 0644); err != nil {
		return err
	}
	return os.WriteFile(filepath.Join(out, manifestFile), append(raw, '\n'), 0644)
}
