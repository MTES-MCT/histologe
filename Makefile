.DEFAULT_GOAL := help
.PHONY: help

DOCKER_COMP   = docker compose
DOCKER_COMP_FILE_TOOLS   = docker-compose.tools.yml
DATABASE_USER = signal_logement
DATABASE_NAME = signal_logement_db
DATABASE_NAME_TEST = $(DATABASE_NAME)_test
DATABASE_URL_POSTGRES = postgresql://signal_logement:signal_logement@signal_logement_postgres:5432/signal_logement_db?serverVersion=18.7&charset=utf8
PATH_DUMP_SQL = data/dump.sql
PATH_MB_DUMP_SQL = data/dump.pgsql
PATH_MB_REPORT_SQL = .docker/metabase/resources-report.sql
PATH_MB_INCIDENT_REPORT_SQL = .docker/metabase/incident-resources.sql
PHPUNIT       = ./vendor/bin/phpunit
PARATEST      = ./vendor/bin/paratest
TEST_PROCESSES ?= 4
SYMFONY       = php bin/console --profile
NPX           = npx
NPM           = npm
METABASE_SYNC_LOCAL_MODE = 1
METABASE_SYNC_IMAGE_NAME     = scalingo-sync-silo-metabase
METABASE_SYNC_SCALINGO_APP = histologe-preprod
METABASE_SYNC_IMAGE_LOCAL    = $(METABASE_SYNC_IMAGE_NAME):local
METABASE_SYNC_SCALINGO_JOB_DOCKERFILE = .docker/scalingo-job/Dockerfile
OVH_SCW_SYNC_DOCKERFILE=.docker/rclone-job/Dockerfile
OVH_SCW_SYNC_IMAGE_NAME=rclone-sync-ovh-scaleway
SCW_REGISTRY   = rg.fr-par.scw.cloud
SCW_NAMESPACE  = signal-logement
VERBOSE       ?=
PHPUNIT_EXTRA = $(if $(VERBOSE),--display-notices --display-phpunit-notices --display-deprecations)

help:
	@grep -E '(^[a-zA-Z0-9_-]+:.*?##.*$$)|(^##)' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}{printf "\033[32m%-30s\033[0m %s\n", $$1, $$2}' | sed -e 's/\[32m##/[33m/'

## Service management
build: ## Install local environment (use SKIP_NPM_BUILD=1 to skip npm-build step)
	@if [ "$(SKIP_NPM_BUILD)" = "1" ]; then \
		echo "Skipping npm-build step"; \
		bash -l -c 'make .check .env .destroy .setup run .sleep composer create-db create-db-test npm-ci mock-stop mock-start'; \
	else \
		bash -l -c 'make .check .env .destroy .setup run .sleep composer create-db create-db-test npm-ci npm-build mock-stop mock-start'; \
	fi
run: ## Start containers
	@echo -e '\e[1;32mStart containers\032'
	@bash -l -c '$(DOCKER_COMP) --profile full up -d'
	@echo -e '\e[1;32mContainers running\032'

run-min: ## Minimum profile environment
	@echo -e '\e[1;32mStart containers with all services\032'
	@bash -l -c '$(DOCKER_COMP) --profile mysql up -d'
	@echo -e '\e[1;32mContainers running with all services\032'

run-pg: ## Minimum profile environment with PostgreSQL (without MySQL)
	@echo -e '\e[1;32mStart containers with PostgreSQL environment\032'
	@bash -l -c '$(DOCKER_COMP) --profile postgres up -d'
	@echo -e '\e[1;32mContainers running with PostgreSQL environment\032'

run-postgres: run-pg ## Alias for run-pg

down: ## Shutdown containers
	@echo -e '\e[1;32mStop containers\032'
	@bash -l -c '$(DOCKER_COMP) --profile "*" down'
	@echo -e '\e[1;32mContainers stopped\032'

sh: ## Log to phpfpm container
	@echo -e '\e[1;32mLog to phpfpm container\032'
	@bash -l -c '$(DOCKER_COMP) exec -it signal_logement_phpfpm bash'

worker: ## Log to php-worker container
	@echo -e '\e[1;32mLog to phpworker container\032'
	@bash -l -c '$(DOCKER_COMP) exec -it signal_logement_phpworker bash'

mysql: ## Log to mysql container
	@echo -e '\e[1;32mLog to mysql container\032[0m'
	@bash -l -c '$(DOCKER_COMP) exec -it signal_logement_mysql mysql -u signal_logement -psignal_logement signal_logement_db'

postgres: ## Log to postgres container
	@echo -e '\e[1;32mLog to postgres container\032[0m'
	@bash -l -c '$(DOCKER_COMP) exec -it signal_logement_postgres psql -U $(DATABASE_USER) -d $(DATABASE_NAME)'

redis: ## Log to redis container
	@echo -e '\e[1;32mLog to redis container\032[0m'
	@bash -l -c '$(DOCKER_COMP) exec -it signal_logement_redis bash'

redis-cli: ## Log to redis-cli
	@echo -e '\e[1;32mLog to redis-cli\032[0m'
	@bash -l -c '$(DOCKER_COMP) exec -it signal_logement_redis redis-cli'

redis-stat: ## Collect stat redis
	@echo -e '\e[1;32mCollect stat-redis\032[0m'
	@bash -l -c '$(DOCKER_COMP) exec -it signal_logement_redis redis-cli --stat'

worker-status:## Get status worker
	@echo -e '\e[1;32mGet status worker\032'
	@bash -l -c '$(DOCKER_COMP) exec -it signal_logement_phpworker supervisorctl status all'

worker-start: ## Start worker
	@echo -e '\e[1;32mStart worker\032'
	@bash -l -c '$(DOCKER_COMP) exec -it signal_logement_phpworker supervisorctl start all'

worker-stop: ## Stop worker
	@echo -e '\e[1;32mStop worker\032'
	@bash -l -c '$(DOCKER_COMP) exec -it signal_logement_phpworker supervisorctl stop all'

worker-exec-failed: ## Consume failed queue
	@echo -e '\e[1;32mConsume failed queue\032'
	@bash -l -c '$(DOCKER_COMP) exec -it signal_logement_phpworker php bin/console messenger:consume failed -vvv'

worker-consume: ## Consume local queue for debug
	@echo -e '\e[1;32mConsume queue\032'
	@bash -l -c '$(DOCKER_COMP) exec -it signal_logement_phpworker php bin/console messenger:consume async_priority_high async scheduler_health_check -vvv'

scheduler-consume: ## Consume scheduler for debug
	@echo -e '\e[1;32mConsume scheduler\033[0m'
	@bash -l -c '$(DOCKER_COMP) exec -it signal_logement_phpworker php bin/console messenger:consume scheduler_esabora -vvv'

esabora-consume: ## Consume scheduler for debug
	@echo -e '\e[1;32mConsume scheduler\033[0m'
	@bash -l -c '$(DOCKER_COMP) exec -it signal_logement_phpworker php bin/console messenger:consume async_esabora -vvv'


scheduler-debug: ## List cron to schedule
	@echo -e '\e[1;32mList cron\033[0m'
	@bash -l -c '$(DOCKER_COMP) exec -it signal_logement_phpworker php bin/console debug:scheduler'

mock-start: ## Start Mock server
	@${DOCKER_COMP} start signal_logement_wiremock && sleep 5
	@${DOCKER_COMP} exec -it signal_logement_phpfpm sh -c "cd tools/wiremock/src/Mock && php AppMock.php"

mock-stop: ## Stop Mock server
	@${DOCKER_COMP} stop signal_logement_wiremock

mock-restart: mock-stop mock-start ## Restart Mock server
	@echo "\033[32m✅ Wiremock restarted successfully.\033[0m"

logs: ## Show container logs
	@$(DOCKER_COMP) logs --follow

.env:
	@bash -l -c 'cp .env.sample .env'

.check:
	@echo "\033[31mWARNING!!!\033[0m Executing this script will reinitialize the project and all of its data"
	@( read -p "Are you sure you wish to continue? [y/N]: " sure && case "$$sure" in [yY]) true;; *) false;; esac )

.destroy:
	@echo "\033[33mRemoving containers ...\033[0m"
	@$(DOCKER_COMP) rm -v --force --stop || true
	@echo "\033[32mContainers removed!\033[0m"

.setup:
	@echo "\033[33mBuilding containers ...\033[0m"
	@$(DOCKER_COMP) build
	@echo "\033[32mContainers built!\033[0m"

## Database
create-db: ## Create database
	@$(DOCKER_COMP) exec signal_logement_phpfpm sh -c "$(SYMFONY) --env=dev doctrine:database:drop --force --no-interaction || true"
	@$(DOCKER_COMP) exec signal_logement_phpfpm sh -c "$(SYMFONY) --env=dev doctrine:database:create --no-interaction"
	@$(DOCKER_COMP) exec signal_logement_phpfpm sh -c "$(SYMFONY) --env=dev messenger:setup-transports --no-interaction"
	@$(DOCKER_COMP) exec signal_logement_phpfpm sh -c "$(SYMFONY) --env=dev doctrine:migrations:migrate --no-interaction"
	@$(DOCKER_COMP) exec signal_logement_phpfpm sh -c "$(SYMFONY) --env=dev doctrine:fixtures:load --no-interaction"

create-db-postgres: ## Reset PostgreSQL database and reload fixtures from Doctrine entities
	@echo "\033[33mResetting PostgreSQL schema...\033[0m"
	@$(DOCKER_COMP) exec signal_logement_postgres psql -v ON_ERROR_STOP=1 -U $(DATABASE_USER) -d $(DATABASE_NAME) -c "DROP SCHEMA public CASCADE; CREATE SCHEMA public;"
	@$(DOCKER_COMP) exec -T signal_logement_postgres psql -v ON_ERROR_STOP=1 -U $(DATABASE_USER) -d $(DATABASE_NAME) < .docker/postgres/extensions.sql
	@$(DOCKER_COMP) exec -T signal_logement_postgres psql -v ON_ERROR_STOP=1 -U $(DATABASE_USER) -d $(DATABASE_NAME) < .docker/postgres/init.sql
	@echo "\033[33mCreating PostgreSQL schema from Doctrine entities...\033[0m"
	@$(DOCKER_COMP) exec -e DATABASE_URL="$(DATABASE_URL_POSTGRES)" signal_logement_phpfpm sh -c "$(SYMFONY) --env=dev doctrine:schema:create --no-interaction"
	@$(DOCKER_COMP) exec -T signal_logement_postgres psql -v ON_ERROR_STOP=1 -U $(DATABASE_USER) -d $(DATABASE_NAME) < .docker/postgres/indexes.sql
	@echo "\033[33mLoading fixtures into PostgreSQL...\033[0m"
	@$(DOCKER_COMP) exec -e DATABASE_URL="$(DATABASE_URL_POSTGRES)" signal_logement_phpfpm sh -c "$(SYMFONY) --env=dev doctrine:fixtures:load --no-interaction"
	@echo "\033[32mPostgreSQL database reset successfully.\033[0m"


anonymize-db-postgres: ## Anonymize PostgreSQL database
	@echo "\033[33mLoading PostgreSQL anonymization rules...\033[0m"
	@$(DOCKER_COMP) exec -T signal_logement_postgres \
		psql -v ON_ERROR_STOP=1 \
		-U $(DATABASE_USER) \
		-d $(DATABASE_NAME) \
		< .docker/postgres/anonymization.sql
	@echo "\033[33mRunning PostgreSQL anonymization...\033[0m"
	@$(DOCKER_COMP) exec signal_logement_postgres \
		psql -v ON_ERROR_STOP=1 \
		-U $(DATABASE_USER) \
		-d $(DATABASE_NAME) \
		-c "SET anon.nosuperuser = off; SELECT anon.anonymize_database();"
	@echo "\033[32mPostgreSQL anonymization completed.\033[0m"

create-db-test: ## Create test database (and parallel clones)
	@$(DOCKER_COMP) exec signal_logement_phpfpm sh -c "$(SYMFONY) --env=test doctrine:database:drop --force --no-interaction || true"
	@$(DOCKER_COMP) exec signal_logement_phpfpm sh -c "$(SYMFONY) --env=test doctrine:database:create --no-interaction"
	@$(DOCKER_COMP) exec signal_logement_phpfpm sh -c "$(SYMFONY) --env=test doctrine:migrations:migrate --no-interaction"
	@$(DOCKER_COMP) exec signal_logement_phpfpm sh -c "$(SYMFONY) --env=test doctrine:fixtures:load --no-interaction"
	@$(MAKE) .create-db-test-parallel

.create-db-test-parallel: ## Clone test database for parallel ParaTest workers (TEST_PROCESSES=4)
	@$(DOCKER_COMP) exec -T signal_logement_mysql sh -ec 'databases=$$(mysql -uroot -proot -NB -e "SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME REGEXP '\''^$(DATABASE_NAME_TEST)[0-9]+$$'\'';"); for db in $$databases; do mysql -uroot -proot -e "DROP DATABASE IF EXISTS \`$$db\`;"; printf "\033[33mDatabase %s dropped successfully\033[0m\n" "$$db"; done'
	@if [ "$(TEST_PROCESSES)" -gt 1 ]; then \
		$(DOCKER_COMP) exec -T signal_logement_mysql sh -ec 'mysqldump -uroot -proot --single-transaction --routines --triggers $(DATABASE_NAME_TEST) > /tmp/test_dump.sql; i=1; while [ $$i -le $(TEST_PROCESSES) ]; do mysql -uroot -proot -e "CREATE DATABASE $(DATABASE_NAME_TEST)$${i}; GRANT ALL PRIVILEGES ON $(DATABASE_NAME_TEST)$${i}.* TO '\''$(DATABASE_USER)'\''@'\''%'\'';"; mysql -uroot -proot $(DATABASE_NAME_TEST)$${i} < /tmp/test_dump.sql; printf "\033[32mDatabase %s created successfully\033[0m\n" "$(DATABASE_NAME_TEST)$${i}"; i=$$((i + 1)); done; rm -f /tmp/test_dump.sql'; \
	fi

.ensure-db-test-parallel:
	@$(DOCKER_COMP) exec -T signal_logement_mysql mysql -uroot -proot -e "USE $(DATABASE_NAME_TEST)$(TEST_PROCESSES)" >/dev/null 2>&1 || $(MAKE) .create-db-test-parallel

create-db-test-postgres: ## Reset PostgreSQL test database and reload fixtures from Doctrine entities
	@echo "\033[33mResetting PostgreSQL schema...\033[0m"
	@$(DOCKER_COMP) exec signal_logement_postgres psql -U $(DATABASE_USER) -d postgres -tAc "SELECT 1 FROM pg_database WHERE datname = '$(DATABASE_NAME_TEST)'" | grep -q 1 || $(DOCKER_COMP) exec signal_logement_postgres psql -v ON_ERROR_STOP=1 -U $(DATABASE_USER) -d postgres -c "CREATE DATABASE $(DATABASE_NAME_TEST)"
	@$(DOCKER_COMP) exec signal_logement_postgres psql -v ON_ERROR_STOP=1 -U $(DATABASE_USER) -d $(DATABASE_NAME_TEST) -c "DROP SCHEMA public CASCADE; CREATE SCHEMA public;"
	@$(DOCKER_COMP) exec -T signal_logement_postgres psql -v ON_ERROR_STOP=1 -U $(DATABASE_USER) -d $(DATABASE_NAME_TEST) < .docker/postgres/extensions.sql
	@$(DOCKER_COMP) exec -T signal_logement_postgres psql -v ON_ERROR_STOP=1 -U $(DATABASE_USER) -d $(DATABASE_NAME_TEST) < .docker/postgres/init.sql
	@echo "\033[33mCreating PostgreSQL schema from Doctrine entities...\033[0m"
	@$(DOCKER_COMP) exec -e DATABASE_URL="$(DATABASE_URL_POSTGRES)" signal_logement_phpfpm sh -c "$(SYMFONY) --env=test doctrine:schema:create --no-interaction"
	@$(DOCKER_COMP) exec -T signal_logement_postgres psql -v ON_ERROR_STOP=1 -U $(DATABASE_USER) -d $(DATABASE_NAME_TEST) < .docker/postgres/indexes.sql
	@echo "\033[33mLoading fixtures into PostgreSQL...\033[0m"
	@$(DOCKER_COMP) exec -e DATABASE_URL="$(DATABASE_URL_POSTGRES)" signal_logement_phpfpm sh -c "$(SYMFONY) --env=test doctrine:fixtures:load --no-interaction"
	@echo "\033[32mPostgreSQL test database reset successfully.\033[0m"

drop-db: ## Drop database
	@$(DOCKER_COMP) exec signal_logement_phpfpm sh -c "$(SYMFONY) --env=dev doctrine:database:drop --force --no-interaction"

load-data: ## Load database from dump
	@$(DOCKER_COMP) exec signal_logement_phpfpm sh -c "$(SYMFONY) --env=dev doctrine:database:drop --force --no-interaction || true"
	@$(DOCKER_COMP) exec signal_logement_phpfpm sh -c "$(SYMFONY) --env=dev doctrine:database:create --no-interaction"
	@pv $(PATH_DUMP_SQL) | $(DOCKER_COMP) exec -T signal_logement_mysql mysql -u $(DATABASE_USER) -psignal_logement $(DATABASE_NAME)
	@$(DOCKER_COMP) exec signal_logement_phpfpm sh -c "$(SYMFONY) --env=dev doctrine:migrations:migrate --no-interaction"

migration: ## Generate migration
	@$(DOCKER_COMP) exec signal_logement_phpfpm sh -c "$(SYMFONY) --env=dev make:migration --no-interaction"

generate-migration: ## Generate empty migration
	@$(DOCKER_COMP) exec signal_logement_phpfpm sh -c "$(SYMFONY) --env=dev doctrine:migrations:generate"

load-migrations: ## Play migrations
	@$(DOCKER_COMP) exec signal_logement_phpfpm sh -c "$(SYMFONY) --env=dev doctrine:migrations:migrate --no-interaction"

execute-migration: ## Execute migration: make execute-migration name=Version20231027135554 direction=up
	@$(DOCKER_COMP) exec signal_logement_phpfpm sh -c "$(SYMFONY) --env=dev doctrine:migrations:execute DoctrineMigrations\\\$(name) --$(direction) --no-interaction"

load-fixtures: ## Load database from fixtures
	@$(DOCKER_COMP) exec signal_logement_phpfpm sh -c "$(SYMFONY) --env=dev doctrine:fixtures:load --no-interaction"

## Executable
composer: ## Install composer dependencies
	@$(DOCKER_COMP) exec -it signal_logement_phpfpm composer install --no-interaction --optimize-autoloader
	@echo "\033[33mInstall tools dependencies ...\033[0m"
	@$(DOCKER_COMP) exec -it signal_logement_phpfpm composer install --working-dir=tools/php-cs-fixer  --no-interaction --optimize-autoloader
	@$(DOCKER_COMP) exec -it signal_logement_phpfpm composer install --working-dir=tools/wiremock  --no-interaction --optimize-autoloader

require: ## Symfony require
	@$(DOCKER_COMP) exec -it signal_logement_phpfpm composer require $(ARGS)

update: ## Symfony update
	@$(DOCKER_COMP) exec -it signal_logement_phpfpm composer update $(ARGS)

npm-ci: ## Install the dependencies in the local node_modules folder
	@$(DOCKER_COMP) exec -it signal_logement_phpfpm $(NPM) ci

npm-build: ## Build the dependencies in the local node_modules folder
	@$(DOCKER_COMP) exec -it signal_logement_phpfpm $(NPM) run build

npm-watch: ## Watch files for changes
	@$(DOCKER_COMP) exec -it signal_logement_phpfpm $(NPM) run watch

npm-audit: ## Run npm audit on main project
	@$(DOCKER_COMP) exec -it signal_logement_phpfpm $(NPM) audit

clear-cache: ## Clear cache prod: make clear-cache env=[dev|prod|test]
	@$(DOCKER_COMP) exec -it signal_logement_phpfpm $(SYMFONY) c:c --env=$(env)

npm-newman-install: ## Install newman CLI
	@$(DOCKER_COMP) exec -it signal_logement_phpfpm sh -c 'cd tools/newman && $(NPM) ci'

cc: clear-cache

clear-pool: ## Clear cache pool: make clear-pool pool=[pool_name]
	@$(DOCKER_COMP) exec -it signal_logement_phpfpm $(SYMFONY) cache:pool:clear $(pool)

console: ## Execute application command
	@echo $(SYMFONY) app:$(app)
	@$(DOCKER_COMP) exec -it signal_logement_phpfpm $(SYMFONY) app:$(app)

symfony: ## Execute symfony command: make symfony cmd="make:entity Signalement"
	@echo $(SYMFONY) $(cmd)
	@$(DOCKER_COMP) exec -it signal_logement_phpfpm $(SYMFONY) $(cmd)

upload: ## Push objects to S3 Bucket
	./scripts/upload-s3.sh $(action) $(zip) $(debug)

sync-sish: mock-restart ## Synchronize SISH status and intervention (use make sync-sish tiers=1 to update profile_declarant)
	@if [ "$(tiers)" = "1" ]; then \
		echo "\033[33mUpdating profile_declarant to 'TIERS_PRO' for reference 2023-12 and 2023-10...\033[0m"; \
		$(DOCKER_COMP) exec -T signal_logement_phpfpm \
			php bin/console doctrine:query:sql \
			"UPDATE signalement SET profile_declarant = 'TIERS_PRO' WHERE reference IN ('2023-12','2023-10');"; \
		echo "\033[32m✅ Update completed successfully.\033[0m"; \
	fi
	@echo "\033[33mSynchronizing SISH...\033[0m"
	@$(DOCKER_COMP) exec signal_logement_phpfpm sh ./scripts/sync-esabora-sish.sh
	@echo "\033[32m✅ SISH synchronization completed.\033[0m"

clean-tasks: ## Clean & Reset task
	@$(DOCKER_COMP) exec signal_logement_phpfpm sh ./scripts/clean.sh

retry-clean-interconnection: ## Retry & Clean interconnection
	@$(DOCKER_COMP) exec signal_logement_phpfpm sh ./scripts/retry-and-clean-interconnections.sh

## Quality
test: ## Run all tests in parallel (TEST_PROCESSES=4, <=1 for sequential PHPUnit) or a single file with FILE=... — use VERBOSE=1 for notices/deprecations
	@if [ -n "$(FILE)" ] || [ "$(TEST_PROCESSES)" -le 1 ]; then \
		$(DOCKER_COMP) exec -e XDEBUG_MODE=off signal_logement_phpfpm sh -c "rm -rf var/cache/test && php -d memory_limit=-1 -d opcache.enable_cli=1 $(PHPUNIT) $(FILE) --stop-on-failure --testdox $(PHPUNIT_EXTRA)"; \
	else \
		$(MAKE) .ensure-db-test-parallel && \
		$(DOCKER_COMP) exec -e XDEBUG_MODE=off signal_logement_phpfpm sh -c "rm -rf var/cache/test && php bin/console cache:warmup --env=test --no-debug && php -d memory_limit=-1 -d opcache.enable_cli=1 $(PARATEST) --processes=$(TEST_PROCESSES) --passthru-php='-d memory_limit=-1 -d opcache.enable_cli=1' --stop-on-failure $(PHPUNIT_EXTRA)"; \
	fi

test-all: ## Run all tests in parallel (TEST_PROCESSES=4, <=1 for sequential PHPUnit) without stopping on failure
	@if [ -n "$(FILE)" ] || [ "$(TEST_PROCESSES)" -le 1 ]; then \
		$(DOCKER_COMP) exec -e XDEBUG_MODE=off signal_logement_phpfpm sh -c "rm -rf var/cache/test && php -d memory_limit=-1 -d opcache.enable_cli=1 $(PHPUNIT) $(FILE) --testdox"; \
	else \
		$(MAKE) .ensure-db-test-parallel && \
		$(DOCKER_COMP) exec -e XDEBUG_MODE=off signal_logement_phpfpm sh -c "rm -rf var/cache/test && php bin/console cache:warmup --env=test --no-debug && php -d memory_limit=-1 -d opcache.enable_cli=1 $(PARATEST) --processes=$(TEST_PROCESSES) --passthru-php='-d memory_limit=-1 -d opcache.enable_cli=1'"; \
	fi

test-coverage: ## Generate PHPUnit coverage report in HTML (TEST_PROCESSES=4)
	@$(MAKE) .ensure-db-test-parallel
	@$(DOCKER_COMP) exec -e XDEBUG_MODE=coverage signal_logement_phpfpm sh -c "rm -rf var/cache/test && php bin/console cache:warmup --env=test --no-debug && php -d memory_limit=-1 -d opcache.enable_cli=1 $(PARATEST) --processes=$(TEST_PROCESSES) --passthru-php='-d memory_limit=-1 -d opcache.enable_cli=1' --coverage-html coverage"

test-e2e: ## Run E2E tests — use FILE=statistiques (or FILE=tests/statistiques.spec.ts) to run a specific test file
	@cd tests/e2e/ ; $(NPX) playwright test $(FILE)

test-e2e-ui: ## Run E2E tests in UI mode — use FILE=statistiques to run a specific test file
	@cd tests/e2e/ ; $(NPX) playwright test --ui $(FILE)

create-test-e2e: ## Open Playwright
	@cd tests/e2e/ ; $(NPX) playwright codegen

playwright-install: ## Open Playwright
	@cd tests/e2e/ ; $(NPX) playwright install

stan: ## Run PHPStan
	@$(DOCKER_COMP) exec -it -e XDEBUG_MODE=off signal_logement_phpfpm sh -c '([ -f var/cache/test/App_KernelTestDebugContainer.xml ] || php bin/console cache:warmup --env=test) && composer stan $(FILE)'

dead-code: ## Run PHPStan dead-code detector
	@$(DOCKER_COMP) exec -it -e XDEBUG_MODE=off signal_logement_phpfpm sh -c '([ -f var/cache/test/App_KernelTestDebugContainer.xml ] || php bin/console cache:warmup --env=test) && composer dead-code $(FILE)'

cs-check: ## Check source code with PHP-CS-Fixer
	@$(DOCKER_COMP) exec -it signal_logement_phpfpm composer cs-check

cs-fix: ## Fix source code with PHP-CS-Fixer
	@$(DOCKER_COMP) exec -it signal_logement_phpfpm composer cs-fix

es-vue-fix: ## Fix vue source code with es-lint --fix
	@$(DOCKER_COMP) exec -it signal_logement_phpfpm npm run es-vue-fix

es-vue-check: ## Fix vue source code with es-lint --fix-dry-run
	@$(DOCKER_COMP) exec -it signal_logement_phpfpm npm run es-vue-check

es-js-fix: ## Fix vanilla js source code with es-lint --fix
	@$(DOCKER_COMP) exec -it signal_logement_phpfpm npm run es-js-fix
	@$(DOCKER_COMP) exec -it signal_logement_phpfpm npm run es-js-prettier-fix

es-js-check: ## Fix vanilla js source code with es-lint --fix-dry-run
	@$(DOCKER_COMP) exec -it signal_logement_phpfpm npm run es-js-check

lighthouse-install: ## Install Lighthouse dependencies
	@cd tools/lighthouse && $(NPM) ci --ignore-scripts

lighthouse-run: ## Run Lighthouse on URL: make lighthouse-run URL=http://localhost:8080
	@cd tools/lighthouse && $(NPX) --no-install lighthouse $(URL) --output-path=report/report.html --view

twig-check: ## Check source code with lint twig
	@$(DOCKER_COMP) exec signal_logement_phpfpm php bin/console lint:twig templates/

## Tools
tools-build: ## [Tools] Install tools (Matomo, ...) local environement
	@bash -l -c 'make .check .tools-destroy .tools-setup tools-run'

tools-run: ## [Tools] Start tools containers
	@echo -e '\e[1;32mStart tools containers\032'
	@bash -l -c '$(DOCKER_COMP) -f $(DOCKER_COMP_FILE_TOOLS) up -d'
	@echo -e '\e[1;32mContainers tools running\032'

tools-down: ## [Tools] Shutdown tools containers
	@echo -e '\e[1;32mStop tools containers\032'
	@bash -l -c '$(DOCKER_COMP) -f $(DOCKER_COMP_FILE_TOOLS) down'
	@echo -e '\e[1;32mContainers tools stopped\032'

tools-logs: ## [Tools] Show container-tools logs
	@$(DOCKER_COMP) -f $(DOCKER_COMP_FILE_TOOLS) logs --follow

matomo-disable-ssl: ## Disable ssl use for matomo local instance
	@docker exec -it histologe-matomo_app-1 sh /var/www/html/update-config-ini.sh

scalingo-update-cli: ## Install/Update Scalingo CLI
	@bash -l -c 'curl -O https://cli-dl.scalingo.com/install && bash install && scalingo --version'

run-concurrency-request: ## Run concurrency request based postman collection ex: make run-concurrency-request nb=5 envName=local|demo
	@bash -l -c 'node ./tools/newman/run_concurrency_request.js nb=$(nb) envName=$(envName)'

metabase-db:
	@bash -l -c '$(DOCKER_COMP) -f $(DOCKER_COMP_FILE_TOOLS) exec metabase_db psql -U metabase -d metabase'

metabase-db-report:
	@test -f "$(PATH_MB_REPORT_SQL)" || \
		(echo "Fichier introuvable : $(PATH_MB_REPORT_SQL)" && exit 1)
	$(DOCKER_COMP) -f $(DOCKER_COMP_FILE_TOOLS) exec -T metabase_db \
		psql -v ON_ERROR_STOP=1 -U metabase -d metabase \
		-f - < "$(PATH_MB_REPORT_SQL)"

metabase-incident-report:
	@test -n "$(METABASE_INCIDENT_DATE_FROM)" || \
		(echo "Variable obligatoire : METABASE_INCIDENT_DATE_FROM" && exit 1)
	@test -n "$(METABASE_INCIDENT_DATE_TO)" || \
		(echo "Variable obligatoire : METABASE_INCIDENT_DATE_TO" && exit 1)
	@test -f "$(PATH_MB_INCIDENT_REPORT_SQL)" || \
		(echo "Fichier introuvable : $(PATH_MB_INCIDENT_REPORT_SQL)" && exit 1)
	$(DOCKER_COMP) -f $(DOCKER_COMP_FILE_TOOLS) exec -T metabase_db \
		psql -v ON_ERROR_STOP=1 \
		-U metabase \
		-d metabase \
		-v date_debut="$(METABASE_INCIDENT_DATE_FROM)" \
		-v date_fin="$(METABASE_INCIDENT_DATE_TO)" \
		-f - < "$(PATH_MB_INCIDENT_REPORT_SQL)"

metabase-db-restore-list:
	@test -f "$(PATH_MB_DUMP_SQL)" || \
		(echo "Fichier introuvable : $(PATH_MB_DUMP_SQL)" && \
		echo "Déposez le dump Metabase à cet emplacement." && exit 1)
	$(DOCKER_COMP) -f $(DOCKER_COMP_FILE_TOOLS) exec -T metabase_db \
		pg_restore --list \
		< "$(PATH_MB_DUMP_SQL)"

metabase-db-restore:
	@test -f "$(PATH_MB_DUMP_SQL)" || \
		(echo "Fichier introuvable : $(PATH_MB_DUMP_SQL)" && \
		echo "Déposez le dump Metabase à cet emplacement." && exit 1)
	$(DOCKER_COMP) -f $(DOCKER_COMP_FILE_TOOLS) exec -T metabase_db \
		pg_restore \
		--clean \
		--if-exists \
		--no-owner \
		--no-privileges \
		--exit-on-error \
		-U metabase \
		-d metabase \
		< "$(PATH_MB_DUMP_SQL)"


## Job sync metabase
scalingo-job-build: ## Build Scalingo sync job container
	@echo "\033[33mBuilding Scalingo job image...\033[0m"
	docker build \
		--no-cache \
		-f $(METABASE_SYNC_SCALINGO_JOB_DOCKERFILE) \
		-t $(METABASE_SYNC_IMAGE_NAME):local \
		.
	@echo "\033[32m✅ Image built: $(METABASE_SYNC_IMAGE_NAME):local\033[0m"
	@echo "\n\033[36m💡 Vous pouvez tester l'image localement en exécutant : make scalingo-job-run\033[0m"
	@echo "\033[33m⚠️  Note : Assurez-vous d'avoir ajouté la variable d'envionnement export SCALINGO_API_TOKEN=xxxxxxxxxxxxxx"
	@echo "   Pour générez un token API : https://dashboard.scalingo.com/account/tokens\033[0m"
	@echo "\n\033[31m/!\ ATTENTION : Vérifiez bien le dernier tag distant avant de pousser /!\ \033[0m"
	@echo "\033[33mTags actuellement présents sur le registry distant https://console.scaleway.com/registry \033[0m"
	@echo "\n\033[35m🚀 RELEASE : Pour pousser l'image, exécutez :"
	@echo "   make scalingo-job-release IMAGE_VERSION=999.999\033[0m"

scalingo-job-run: ## Run Scalingo sync job locally
	@echo "\033[33mRunning Scalingo job locally...\033[0m"
	docker run --rm \
		-e SCALINGO_API_TOKEN=$(METABASE_SYNC_SCALINGO_API_TOKEN) \
		-e METABASE_SYNC_SCALINGO_APP=$(METABASE_SYNC_SCALINGO_APP) \
		-e METABASE_SYNC_LOCAL_MODE=1 \
		$(METABASE_SYNC_IMAGE_NAME):local

scalingo-job-tag: ## Tag the local image with a version for Scaleway registry - make scalingo-job-tag IMAGE_VERSION=1.0.x
	@echo "Tagging image $(METABASE_SYNC_IMAGE_LOCAL) as $(IMAGE_VERSION)"
	docker tag $(METABASE_SYNC_IMAGE_LOCAL) \
		$(SCW_REGISTRY)/$(SCW_NAMESPACE)/$(METABASE_SYNC_IMAGE_NAME):$(IMAGE_VERSION)

scalingo-job-push: ## Push the versioned image to Scaleway registry - make scalingo-job-push IMAGE_VERSION=1.0.x
	@echo "Pushing image version $(IMAGE_VERSION) to Scaleway registry"
	docker push \
		$(SCW_REGISTRY)/$(SCW_NAMESPACE)/$(METABASE_SYNC_IMAGE_NAME):$(IMAGE_VERSION)

scalingo-job-release: scalingo-job-tag scalingo-job-push ## Tag and push image to Scaleway - make scalingo-job-release IMAGE_VERSION=1.0.x

## Job sync s3
ovh-scw-sync-build: ## Build rclone OVH -> Scaleway sync job image
	@echo "\033[33mBuilding rclone sync job image...\033[0m"
	docker build \
		-f $(OVH_SCW_SYNC_DOCKERFILE) \
		-t $(OVH_SCW_SYNC_IMAGE_NAME):local \
		.
	@echo "\033[32m✅ Image built: $(OVH_SCW_SYNC_IMAGE_NAME):local\033[0m"


ovh-scw-sync-run: ## Run rclone sync job locally in LOCAL MODE (quick check)
	@echo "\033[33mRunning rclone sync job locally (LOCAL MODE)...\033[0m"
	docker run --rm --network=histologe_default \
		-e RCLONE_MAX_DURATION="$(RCLONE_MAX_DURATION)" \
		-e SIGNAL_LOGEMENT_PROD_URL="$(SIGNAL_LOGEMENT_PROD_URL)" \
		-e SEND_ERROR_EMAIL_TOKEN="$(SEND_ERROR_EMAIL_TOKEN)" \
		-e RCLONE_SRC="$(OVH_SCW_SYNC_RCLONE_SRC)" \
		-e RCLONE_DST="$(OVH_SCW_SYNC_RCLONE_DST)" \
		-e RCLONE_CONFIG_OVH_S3_ACCESS_KEY_ID="$(OVH_SCW_SYNC_OVH_ACCESS_KEY_ID)" \
		-e RCLONE_CONFIG_OVH_S3_SECRET_ACCESS_KEY="$(OVH_SCW_SYNC_OVH_SECRET_ACCESS_KEY)" \
		-e RCLONE_CONFIG_OVH_S3_ENDPOINT="$(OVH_SCW_SYNC_OVH_ENDPOINT)" \
		-e RCLONE_CONFIG_SCALEWAY_S3_ACCESS_KEY_ID="$(OVH_SCW_SYNC_SCW_ACCESS_KEY_ID)" \
		-e RCLONE_CONFIG_SCALEWAY_S3_SECRET_ACCESS_KEY="$(OVH_SCW_SYNC_SCW_SECRET_ACCESS_KEY)" \
		-e RCLONE_CONFIG_SCALEWAY_S3_ENDPOINT="$(OVH_SCW_SYNC_SCW_ENDPOINT)" \
		$(OVH_SCW_SYNC_IMAGE_NAME):local

ovh-scw-sync-release: ## Tag and push image to Scaleway registry - make ovh-scw-sync-release IMAGE_VERSION=1.0.x
	@echo "\033[33mTagging & pushing rclone sync image...\033[0m"
	@: "$${IMAGE_VERSION:?Missing IMAGE_VERSION (ex: 1.0.0)}"
	docker tag $(OVH_SCW_SYNC_IMAGE_NAME):local \
		$(SCW_REGISTRY)/$(SCW_NAMESPACE)/$(OVH_SCW_SYNC_IMAGE_NAME):$${IMAGE_VERSION}
	docker push \
		$(SCW_REGISTRY)/$(SCW_NAMESPACE)/$(OVH_SCW_SYNC_IMAGE_NAME):$${IMAGE_VERSION}
	@echo "\033[32m✅ Pushed: $(SCW_REGISTRY)/$(SCW_NAMESPACE)/$(OVH_SCW_SYNC_IMAGE_NAME):$${IMAGE_VERSION}\033[0m"

.tools-destroy:
	@echo "\033[33mRemoving tools containers ...\033[0m"
	@$(DOCKER_COMP) -f $(DOCKER_COMP_FILE_TOOLS) rm -v --force --stop || true
	@echo "\033[32mContainers removed!\033[0m"

.tools-setup:
	@echo "\033[33mBuilding tools containers ...\033[0m"
	@$(DOCKER_COMP) -f $(DOCKER_COMP_FILE_TOOLS) pull
	@echo "\033[32mContainers built!\033[0m"

.sleep:
	@sleep 30
