.PHONY: build test phpstan shell

build:
	docker compose build

test: build
	docker compose run --rm test

phpstan: build
	docker compose run --rm phpstan

shell: build
	docker compose run --rm app bash
