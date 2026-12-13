# Shortcuts for the docker compose dev environment. Run `make help`.
.DEFAULT_GOAL := help
DC := docker compose
EXEC := $(DC) exec app

help: ## List commands
	@grep -E '^[a-zA-Z_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-10s\033[0m %s\n", $$1, $$2}'

up: ## Build (if needed) and start every service
	$(DC) up -d --build

down: ## Stop every service
	$(DC) down

logs: ## Follow logs of all services
	$(DC) logs -f

shell: ## Shell inside the app container
	$(EXEC) bash

test: ## Run the Pest suite
	$(EXEC) php artisan test

lint: ## Fix code style with Pint
	$(EXEC) ./vendor/bin/pint

analyse: ## Static analysis with Larastan
	$(EXEC) ./vendor/bin/phpstan analyse --memory-limit=1G

check: ## Everything CI runs: pint --test, phpstan, tests
	$(EXEC) ./vendor/bin/pint --test
	$(EXEC) ./vendor/bin/phpstan analyse --no-progress --memory-limit=1G
	$(EXEC) php artisan test

fresh: ## Drop and re-run all migrations (+ seeders)
	$(EXEC) php artisan migrate:fresh --seed

.PHONY: help up down logs shell test lint analyse check fresh
