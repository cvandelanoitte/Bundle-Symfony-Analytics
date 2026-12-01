# The bundle's QA, in Docker (README.md, Development): PHP 8.5 with pdo_pgsql
# and pcov, and a PostgreSQL 17 started for the tests (make down removes it).
IMAGE := issl-analytics-bundle-qa
NETWORK := issl-analytics-bundle
DB := issl-analytics-bundle-db
RUN := docker run --rm -u "$$(id -u):$$(id -g)" -e HOME=/tmp -v "$$PWD":/app -w /app
DB_ALIAS := db

.PHONY: qa image install db test stan cs cs-fix down

qa: install test stan cs ## The whole chain: tests with coverage, PHPStan, the coding standard

image:
	docker build -q -t $(IMAGE) docker/test > /dev/null

install: image ## The dependencies, and the QA tools apart in tools/
	$(RUN) $(IMAGE) composer install --no-interaction --no-progress
	$(RUN) $(IMAGE) composer install --no-interaction --no-progress --working-dir=tools

db: image ## PostgreSQL 17 on a network of its own, reachable as "db"
	docker network inspect $(NETWORK) > /dev/null 2>&1 || docker network create $(NETWORK) > /dev/null
	docker inspect $(DB) > /dev/null 2>&1 || docker run -d --name $(DB) --network $(NETWORK) --network-alias $(DB_ALIAS) \
		-e POSTGRES_USER=analytics -e POSTGRES_PASSWORD=analytics -e POSTGRES_DB=analytics postgres:17-alpine > /dev/null
	until docker exec $(DB) pg_isready -U analytics -d analytics > /dev/null 2>&1; do sleep 1; done

test: db ## PHPUnit, with the coverage summary
	$(RUN) --network $(NETWORK) $(IMAGE) php vendor/bin/phpunit --coverage-text --only-summary-for-coverage-text

stan: image ## PHPStan, level max
	$(RUN) $(IMAGE) php -d memory_limit=1G tools/vendor/bin/phpstan analyse --no-progress

cs: image ## The coding standard (dry run)
	$(RUN) $(IMAGE) php tools/vendor/bin/php-cs-fixer fix --dry-run --diff

cs-fix: image ## Apply the coding standard
	$(RUN) $(IMAGE) php tools/vendor/bin/php-cs-fixer fix

down: ## Remove the database and its network
	docker rm -f $(DB) > /dev/null 2>&1 || true
	docker network rm $(NETWORK) > /dev/null 2>&1 || true
