SHELL := /bin/sh

.PHONY: bootstrap up down logs ps api-test api-lint api-format web-test web-lint web-format agent-test agent-lint agent-format agent-build test lint format build docker-build smoke prod-config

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

ps:
	docker compose ps

api-test:
	cd apps/api && php artisan test

api-lint:
	cd apps/api && composer lint

api-format:
	cd apps/api && composer format

web-test:
	cd apps/web && npm run test:ci

web-lint:
	cd apps/web && npm run lint

web-format:
	cd apps/web && npm run format

agent-test:
	cd apps/agent && go test ./...

agent-lint:
	cd apps/agent && go vet ./...

agent-format:
	cd apps/agent && gofmt -w $$(find . -name '*.go' -not -path './vendor/*')

build:
	cd apps/web && npm run build:prod
	cd apps/agent && go build ./cmd/agent

agent-build:
	cd apps/agent && go build ./cmd/agent

test: api-test web-test agent-test

lint: api-lint web-lint agent-lint

format: api-format web-format agent-format

docker-build:
	docker build -f apps/api/Dockerfile -t backup-api:local .
	docker build -f apps/web/Dockerfile -t backup-web:local .
	docker build -f apps/agent/Dockerfile -t backup-agent:local .

smoke:
	./scripts/smoke-test.sh

prod-config:
	docker compose --env-file infra/compose/.env.production.example -f infra/compose/docker-compose.production.yml config > /dev/null
