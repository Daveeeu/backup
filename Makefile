SHELL := /bin/sh

.PHONY: bootstrap up down logs api-test web-test agent-test test build

bootstrap:
	cd apps/api && composer install
	cd apps/web && npm install
	cd apps/agent && go mod tidy

up:
	docker compose up --build

down:
	docker compose down --remove-orphans

logs:
	docker compose logs -f

api-test:
	cd apps/api && php artisan test

web-test:
	cd apps/web && npm test

agent-test:
	cd apps/agent && go test ./...

test: api-test web-test agent-test

build:
	cd apps/web && npm run build
	cd apps/agent && go build ./cmd/agent
