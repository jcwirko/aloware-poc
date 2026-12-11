export USER_ID := $(shell id -u)
export GROUP_ID := $(shell id -g)

.PHONY: up down

up:
	@test -f .env || cp .env.example .env
	docker compose build
	docker compose up -d --wait postgres
	docker compose run --rm --no-deps php sh /usr/local/bin/laravel-setup.sh
	docker compose up -d --wait

down:
	docker compose down
