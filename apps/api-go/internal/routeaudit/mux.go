// Package routeaudit lists the methods and patterns registered by the real
// pilot servers. Listing does not start a listener or call any handlers.
package routeaudit

import (
	"fmt"
	"net/http"
	"os"
	"strings"
)

type Mux struct {
	http.ServeMux
	target   string
	Patterns []string
}

func List(target string) *Mux { return &Mux{target: target} }
func New(target string) *Mux {
	m := &Mux{}
	if len(os.Args) == 2 && os.Args[1] == "-list-routes" {
		m.target = target
	}
	return m
}
func (m *Mux) Listing() bool { return m.target != "" }
func (m *Mux) HandleFunc(pattern string, handler func(http.ResponseWriter, *http.Request)) {
	m.ServeMux.HandleFunc(pattern, handler)
	m.Patterns = append(m.Patterns, pattern)
	if m.Listing() && strings.Contains(pattern, " /api/") {
		fmt.Println(m.target, pattern)
	}
}
