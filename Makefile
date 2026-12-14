.PHONY: setup up down logs migrate test assets shell

setup: up

up:
	@test -f .env || cp .env.example .env
	docker compose --profile tools run --rm assets
	docker compose up -d --build --wait
	@if grep -q '^APP_KEY=$$' .env; then docker compose exec app php artisan key:generate; fi
	docker compose exec app php artisan migrate

down:
	docker compose down

logs:
	docker compose logs -f app web postgres

migrate:
	docker compose exec app php artisan migrate

test:
	docker compose exec app php artisan test

assets:
	docker compose --profile tools run --rm assets

shell:
	docker compose exec app sh
