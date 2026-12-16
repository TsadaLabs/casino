package commands

import (
	"fmt"
	"net/http"
	"regexp"
	"strconv"
	"strings"
	"unicode/utf8"
)

type referenceKind string

const (
	countryKind  referenceKind = "country"
	languageKind referenceKind = "language"
	currencyKind referenceKind = "currency"
)

var currencyCode = regexp.MustCompile("^[A-Za-z0-9]+$")
var countryCode = regexp.MustCompile("^[A-Za-z]{2}$")
var phoneCode = regexp.MustCompile(`^\+[0-9]{1,6}$`)
var languageCode = regexp.MustCompile(`^[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})?$`)
var localePattern = regexp.MustCompile(`^[a-z]{2,3}(-[A-Z]{2})?$`)

func countryInput(w http.ResponseWriter, input fields, create bool) (fields, bool) {
	return referenceInput(w, input, create, countryKind)
}

func referenceInput(w http.ResponseWriter, input fields, create bool, kind referenceKind) (fields, bool) {
	out := fields{}
	issues := map[string][]string{}
	first := ""
	count := 0
	add := func(key, reason string) {
		message := "The " + strings.ReplaceAll(key, "_", " ") + " field " + reason + "."
		if count == 0 {
			first = message
		}
		issues[key] = append(issues[key], message)
		count++
	}
	keys := []string{"code", "name", "phone_code", "is_restricted", "is_enabled", "sort_order"}
	if kind == currencyKind {
		keys = []string{"code", "name", "symbol", "precision", "is_default", "is_enabled", "sort_order"}
	}
	if kind == languageKind {
		keys = []string{"code", "name", "native_name", "locale", "is_default", "is_enabled", "sort_order"}
	}
	for _, key := range keys {
		value, present := input[key]
		if text, ok := value.(string); ok {
			value = strings.TrimSpace(text)
			if value == "" {
				value = nil
			}
		}
		if create && (key == "code" || key == "name" || key == "locale") && value == nil {
			add(key, "is required")
			continue
		}
		if !present {
			continue
		}
		if value == nil && (key == "phone_code" || key == "native_name" || key == "symbol" || create) {
			out[key] = nil
			continue
		}
		switch key {
		case "code", "name", "phone_code", "native_name", "locale", "symbol":
			text, ok := value.(string)
			if !ok {
				add(key, "must be a string")
				continue
			}
			length := utf8.RuneCountInString(text)
			if key == "symbol" && length > 20 {
				add(key, "must not be greater than 20 characters")
			}
			if key == "code" && kind == currencyKind {
				if length > 10 {
					add(key, "must not be greater than 10 characters")
				}
				if !currencyCode.MatchString(text) {
					add(key, "format is invalid")
				}
				text = strings.ToUpper(text)
			} else if key == "code" && kind == languageKind {
				if length < 2 {
					add(key, "must be at least 2 characters")
				}
				if length > 10 {
					add(key, "must not be greater than 10 characters")
				}
				if !languageCode.MatchString(text) {
					add(key, "format is invalid")
				}
				text = strings.ToLower(text)
			} else if key == "code" {
				if length != 2 {
					add(key, "must be 2 characters")
				}
				if !countryCode.MatchString(text) {
					add(key, "format is invalid")
				}
				text = strings.ToUpper(text)
			}
			if key == "locale" {
				if length > 16 {
					add(key, "must not be greater than 16 characters")
				}
				if !localePattern.MatchString(text) {
					add(key, "format is invalid")
				}
			}
			if (key == "name" || key == "native_name") && length > 255 {
				add(key, "must not be greater than 255 characters")
			}
			if key == "phone_code" {
				if length > 8 {
					add(key, "must not be greater than 8 characters")
				}
				if !phoneCode.MatchString(text) {
					add(key, "format is invalid")
				}
			}
			out[key] = text
		case "is_enabled", "is_restricted", "is_default":
			switch value {
			case true, "1", float64(1):
				out[key] = true
			case false, "0", float64(0):
				out[key] = false
			default:
				add(key, "must be true or false")
			}
		case "sort_order", "precision":
			n, err := strconv.ParseInt(fmt.Sprint(value), 10, 32)
			if err != nil {
				add(key, "must be an integer")
			} else {
				if key == "precision" && n < 0 {
					add(key, "must be at least 0")
				} else if key == "precision" && n > 18 {
					add(key, "must not be greater than 18")
				} else {
					out[key] = int32(n)
				}
			}
		}
	}
	if count == 0 {
		return out, true
	}
	if count == 2 {
		first += " (and 1 more error)"
	} else if count > 2 {
		first += fmt.Sprintf(" (and %d more errors)", count-1)
	}
	send(w, 422, fields{"message": first, "errors": issues})
	return nil, false
}
