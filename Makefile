SHELL := /bin/bash

.PHONY: help dev-up dev-down dev-restart prod-up prod-down prod-restart check-prod-env test-safe

help:
	@echo "Available targets:"
	@echo "  make dev-up          - Start local dev stack (build + up)"
	@echo "  make dev-down        - Stop local dev/test stack and cleanup"
	@echo "  make dev-restart     - Restart local dev stack"
	@echo "  make prod-up         - Pull and start production compose stack"
	@echo "  make prod-down       - Stop production compose stack"
	@echo "  make prod-restart    - Restart production compose stack"
	@echo "  make check-prod-env  - Validate required production env vars"
	@echo "  make test-safe       - Run guarded API tests"
	@echo "  make test-safe ARGS='--filter=UserTest'"

dev-up:
	./scripts/dev-up.sh

dev-down:
	./scripts/dev-down.sh

dev-restart: dev-down dev-up

prod-up:
	./scripts/prod-up.sh

prod-down:
	./scripts/prod-down.sh

prod-restart: prod-down prod-up

check-prod-env:
	./scripts/check-prod-env.sh

test-safe:
	./scripts/test-safe.sh $(ARGS)
