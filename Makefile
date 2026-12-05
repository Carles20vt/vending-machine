# Every target runs inside the Docker dev image by default.
# To run on the host instead (PHP 8.4 + Composer installed): make <target> RUN=
RUN ?= docker compose run --rm --no-deps app

# The dev image runs as the host user, so files written to the bind mount
# keep the host ownership.
export HOST_UID := $(shell id -u)
export HOST_GID := $(shell id -g)

PROD_IMAGE := vending-machine:prod
DEMO_SEQUENCES := "1, 0.25, 0.25, GET-SODA" "0.10, 0.10, RETURN-COIN" "1, GET-WATER"

.DEFAULT_GOAL := help

.PHONY: help build install composer-check test test-unit test-integration test-specification test-acceptance coverage stan cs cs-fix arch qa hooks reset prod demo prod-check

help: ## Show the available targets
	@grep -E '^[a-z-]+:.*## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*## "}; {printf "  \033[36m%-18s\033[0m %s\n", $$1, $$2}'

build: ## Build the Docker dev image
	docker compose build

install: ## Install the Composer dependencies
	$(RUN) composer install --no-interaction

test: test-unit test-integration test-specification test-acceptance ## Run every test suite

test-unit: ## Run the unit tests
	$(RUN) vendor/bin/phpunit --testsuite unit

test-integration: ## Run the integration tests
	$(RUN) vendor/bin/phpunit --testsuite integration

test-specification: ## Check that every acceptance criterion of the spec has its scenario
	$(RUN) vendor/bin/phpunit --testsuite specification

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

prod: ## Build the production image (vending-machine:prod)
	docker build --target prod -t $(PROD_IMAGE) .

# The storage of `demo` and `prod-check`: database (default) or json.
export VENDING_STORAGE

demo: prod ## Run the challenge examples and the status on the production image
	@set -e; volume=vending-demo-$$$$; \
	trap 'docker volume rm $$volume > /dev/null 2>&1 || true' EXIT; \
	for sequence in $(DEMO_SEQUENCES); do \
		echo "\$$ vending run \"$$sequence\""; \
		docker run --rm -e VENDING_STORAGE -v $$volume:/app/var/state $(PROD_IMAGE) run "$$sequence"; \
	done; \
	echo "\$$ vending status"; \
	docker run --rm -e VENDING_STORAGE -v $$volume:/app/var/state $(PROD_IMAGE) status

prod-check: prod ## Check the exact output of the challenge examples on the production image
	scripts/check-prod-image.sh $(PROD_IMAGE)

reset: ## Delete the stored machines; each one is installed again from its preset on first use
	rm -rf var/state

hooks: ## Install the git hooks (coding style and lint before each commit)
	git config core.hooksPath .githooks
