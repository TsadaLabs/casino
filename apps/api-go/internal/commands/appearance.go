package commands

import (
	"net/http"
	"regexp"
	"strings"
)

var themeColor = regexp.MustCompile("^#[a-fA-F0-9]{6}$")

func (s apiService) saveAppearance(w http.ResponseWriter, r *http.Request) {
	actor, ok := s.adminActor(w, r)
	if !ok {
		return
	}
	input, ok := catalogInput(w, r)
	if !ok {
		return
	}
	mode, _ := input["mode"].(string)
	if mode != "dark" && mode != "light" && mode != "auto" {
		invalid(w, "mode", "Choose dark, light or auto.")
		return
	}
	allow, ok := input["allow_switch"].(bool)
	if !ok {
		invalid(w, "allow_switch", "Choose whether players can switch themes.")
		return
	}
	settings := fields{"mode": mode, "allow_switch": allow}
	for _, theme := range []string{"dark", "light"} {
		palette, _ := input[theme].(map[string]any)
		colors := fields{}
		for _, key := range []string{"background", "surface", "raised", "border", "text", "muted", "accent", "on_accent", "link"} {
			color, _ := palette[key].(string)
			if !themeColor.MatchString(color) {
				invalid(w, theme+"."+key, "Enter a six-digit hex color such as #10b981.")
				return
			}
			colors[key] = strings.ToLower(color)
		}
		settings[theme] = colors
	}
	s.saveSiteSetting(w, r, actor.ID, "appearance", settings)
}
