.DEFAULT_GOAL := help

.PHONY: help setup up backend-up agent-up down status logs smoke test

help:
	@printf '%s\n' \
		'make setup       Prepare missing environment files and the local media IP' \
		'make up          Set up and start the backend, LiveKit, and Python agent' \
		'make backend-up  Set up the backend, calendar, browser assets, and Swagger' \
		'make agent-up    Build and recreate LiveKit and the Python agent together' \
		'make down        Stop both stacks and preserve database data' \
		'make status      Show the containers in both stacks' \
		'make logs        Follow voice agent and LiveKit logs (Ctrl+C to exit)' \
		'make smoke       Check worker registration and dispatch without a model call' \
		'make test        Run backend, browser, and agent tests'

setup:
	@if [ -f backend/.env ]; then \
		printf '%s\n' 'backend/.env already exists; preserved.'; \
	else \
		cp backend/.env.example backend/.env && printf '%s\n' 'Created backend/.env.'; \
	fi
	@if [ -f agent/.env ]; then \
		printf '%s\n' 'agent/.env already exists; preserved.'; \
	else \
		cp agent/.env.example agent/.env && printf '%s\n' 'Created agent/.env.'; \
	fi
	@if ! grep -q '^LIVEKIT_NODE_IP=' agent/.env; then \
		media_ip="$${LIVEKIT_NODE_IP:-}"; \
		if [ -z "$$media_ip" ] && [ "$$(uname -s)" = Darwin ]; then \
			interface="$$(route -n get default 2>/dev/null | awk '/interface:/ { print $$2; exit }')"; \
			media_ip="$$(ipconfig getifaddr "$${interface:-en0}" 2>/dev/null || true)"; \
			if [ -z "$$media_ip" ]; then \
				printf '%s\n' 'Could not detect the Mac LAN IP. Run make setup LIVEKIT_NODE_IP=<your LAN IPv4>.' >&2; \
				exit 1; \
			fi; \
		fi; \
		if [ -n "$$media_ip" ]; then \
			printf '\nLIVEKIT_NODE_IP=%s\n' "$$media_ip" >> agent/.env || exit 1; \
			printf '%s\n' 'Added LIVEKIT_NODE_IP to agent/.env.'; \
		else \
			printf '%s\n' 'LIVEKIT_NODE_IP was not detected. Configure it in agent/.env if required by your network.'; \
		fi; \
	else \
		printf '%s\n' 'LIVEKIT_NODE_IP already configured; preserved.'; \
	fi
	@printf '\n%s\n' 'Setup complete. Check GOOGLE_API_KEY in agent/.env, then run make up to start the services.'

# Keep startup sequential even when invoked with make -j.
up:
	$(MAKE) backend-up
	$(MAKE) agent-up
	$(MAKE) smoke

backend-up: setup
	@command -v npm >/dev/null || { printf '%s\n' 'Install Node.js 24 LTS and npm before starting the backend.' >&2; exit 1; }
	$(MAKE) -C backend up
	cd backend && docker compose exec -T php php artisan db:seed --class=CalendarConnectionSeeder --no-interaction
	cd backend && docker compose exec -T php php artisan l5-swagger:generate
	cd backend && npm ci && npm run build

agent-up: setup
	cd agent && docker compose up -d --build --force-recreate --wait

down:
	cd agent && docker compose down
	$(MAKE) -C backend down

status:
	cd backend && docker compose ps
	cd agent && docker compose ps

logs:
	cd agent && docker compose logs -f agent livekit

smoke:
	cd agent && docker compose exec -T agent python -m aloware_agent.smoke

test:
	cd backend && docker compose exec -T php php artisan test
	cd backend && node --experimental-test-module-mocks --test tests/Browser/voice.test.js
	cd agent && docker compose exec -T agent python -m unittest discover -s tests -v
