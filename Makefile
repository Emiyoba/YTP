# Youth Talent Portal - developer task shortcuts.
#
# Requires GNU make (available in WSL2 / Linux / macOS). On Windows without
# make, use infrastructure/scripts/check-web.ps1 or run the npm scripts directly.
#
# Docker targets (up, down, logs, api-test, migrate, ...) are added in the
# Docker phase of M0.

WEB_DIR := apps/web

.PHONY: help web-install web-dev web-lint web-typecheck web-test web-build web-check

help: ## List available targets
	@grep -E '^[a-zA-Z_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  %-16s %s\n", $$1, $$2}'

web-install: ## Install web dependencies from the lockfile
	cd $(WEB_DIR) && npm ci

web-dev: ## Run the Next.js dev server on http://localhost:3000
	cd $(WEB_DIR) && npm run dev

web-lint: ## Lint the web app
	cd $(WEB_DIR) && npm run lint

web-typecheck: ## Type-check the web app
	cd $(WEB_DIR) && npm run typecheck

web-test: ## Run web unit/component tests
	cd $(WEB_DIR) && npm test

web-build: ## Production build of the web app
	cd $(WEB_DIR) && npm run build

web-check: ## Lint, type-check, test and build the web app
	cd $(WEB_DIR) && npm run check
