SHELL := /bin/bash

.PHONY: help dev-up dev-down dev-restart test-safe test-operator test-release

help:
	@echo "make dev-up | dev-down | dev-restart"
	@echo "make test-safe [ARGS=--unit|--contracts|--filter=GoRegex]"
	@echo "make test-operator | test-release"

dev-up:
	./scripts/dev-up.sh

dev-down:
	./scripts/dev-down.sh

dev-restart: dev-down dev-up

test-safe:
	./scripts/test-safe.sh $(ARGS)

test-operator:
	./scripts/test-operator.sh

test-release:
	./scripts/test-go-release.sh
