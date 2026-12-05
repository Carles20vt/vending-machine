# Every target runs inside the Docker dev image by default.
# To run on the host instead (PHP 8.4 + Composer installed): make <target> RUN=
RUN ?= docker compose run --rm --no-deps app

# The dev image runs as the host user, so files written to the bind mount
# keep the host ownership.
export HOST_UID := $(shell id -u)
export HOST_GID := $(shell id -g)

.DEFAULT_GOAL := help

.PHONY: help build install composer-check test test-unit test-integration test-acceptance coverage stan cs cs-fix arch qa hooks reset

help: ## Show the available targets
	@grep -E '^[a-z-]+:.*## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*## "}; {printf "  \033[36m%-18s\033[0m %s\n", $$1, $$2}'

build: ## Build the Docker dev image
	docker compose build

install: ## Install the Composer dependencies
	$(RUN) composer install --no-interaction

test: test-unit test-integration test-acceptance ## Run every test suite

test-unit: ## Run the unit tests
	$(RUN) vendor/bin/phpunit --testsuite unit

test-integration: ## Run the integration tests
	$(RUN) vendor/bin/phpunit --testsuite integration

test-acceptance: ## Run the acceptance scenarios (Behat)
	$(RUN) vendor/bin/behat --no-interaction

coverage: ## Run the PHPUnit suites with an HTML coverage report in coverage/
	$(RUN) vendor/bin/phpunit --coverage-html coverage --coverage-text

composer-check: ## Validate composer.json and audit dependencies for known vulnerabilities
	$(RUN) composer validate --strict
	$(RUN) composer audit

stan: ## Run the static analysis (PHPStan, level max)
	$(RUN) vendor/bin/phpstan analyse --no-progress

cs: ## Check the coding style
	$(RUN) vendor/bin/php-cs-fixer check --diff

cs-fix: ## Fix the coding style
	$(RUN) vendor/bin/php-cs-fixer fix

arch: ## Check the architecture dependency rules (Deptrac)
	$(RUN) vendor/bin/deptrac analyse --no-progress --fail-on-uncovered

qa: composer-check cs stan arch test ## Run every quality gate

reset: ## Delete the stored machines; each one is installed again from its preset on first use
	rm -rf var/state

hooks: ## Install the git hooks (coding style and lint before each commit)
	git config core.hooksPath .githooks
