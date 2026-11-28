# Youth Talent Portal - developer task shortcuts.
#
# Requires GNU make (available in WSL2 / Linux / macOS). On Windows without
# make, run the docker compose / npm commands shown below directly, or use
# infrastructure/scripts/check-web.ps1 and check-stack.ps1.

WEB_DIR := apps/web
DC      := docker compose
ARTISAN := $(DC) exec api php artisan

.PHONY: help up down restart ps logs migrate super-admin api-test api-pint api-shell e2e \
        check web-install web-dev web-lint web-typecheck web-test web-build web-check

help: ## List available targets
	@grep -E '^[a-zA-Z_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  %-16s %s\n", $$1, $$2}'

# ---- Docker stack ----
up: ## Build and start every service in the background
	$(DC) up -d --build

down: ## Stop and remove containers (data volumes are kept)
	$(DC) down

restart: ## Restart every service
	$(DC) restart

ps: ## Show service status and health
	$(DC) ps

logs: ## Follow logs of all services (Ctrl+C to stop)
	$(DC) logs -f --tail=100

migrate: ## Run database migrations and sync roles/permissions (development database)
	$(ARTISAN) migrate --seed

super-admin: ## Create an IAZ super administrator (interactive)
	$(ARTISAN) ytp:create-super-admin

api-test: ## Run API tests (Unit, Feature, Integration) against ytp_test
	$(ARTISAN) test

api-pint: ## Check API code style
	$(DC) exec api ./vendor/bin/pint --test

api-shell: ## Open a shell in the API container
	$(DC) exec api sh

check: api-test api-pint web-check ## Run every check (stack must be up)

# ---- Web app (runs on the host) ----
web-install: ## Install web dependencies from the lockfile
	cd $(WEB_DIR) && npm ci

web-dev: ## Run the Next.js dev server on the host (stop the `web` container first)
	cd $(WEB_DIR) && npm run dev

web-lint: ## Lint the web app
	cd $(WEB_DIR) && npm run lint

web-typecheck: ## Type-check the web app
	cd $(WEB_DIR) && npm run typecheck

web-test: ## Run web unit/component tests
	cd $(WEB_DIR) && npm test

web-build: ## Production build of the web app
	cd $(WEB_DIR) && npm run build

e2e: ## Playwright end-to-end tests against the running stack
	cd $(WEB_DIR) && npm run e2e

web-check: ## Lint, type-check, test and build the web app
	cd $(WEB_DIR) && npm run check
