# Aloware voice agent POC

A browser voice receptionist that checks availability and creates a simulated
meeting reservation after explicit verbal confirmation. Laravel owns scheduling
and persistence; Python, LiveKit, and Gemini handle the voice conversation.

| Component | Responsibility | Details |
| --- | --- | --- |
| `backend/` | Laravel API, availability, bookings, PostgreSQL, and browser UI | [Backend README](backend/README.md) |
| `agent/` | Python 3.13 voice worker and self-hosted LiveKit | [Agent README](agent/README.md) |

## Requirements

- Docker Desktop running, with Docker Compose v2 supporting `--wait`.
- Make and Node.js 24 LTS with npm. PHP, Composer, and Python run inside Docker.
- Google Gemini Developer API key with access and quota for the configured Live
  model. Obtain it in [Google AI Studio](https://aistudio.google.com/api-keys).
- For the documented audio setup, Docker Desktop on macOS and Chrome on the same
  computer. Allow microphone access on localhost.

## First startup

Clone the repository and enter its root directory:

```bash
git clone https://github.com/jcwirko/aloware-poc.git
cd aloware-poc
```

Run all remaining commands below from the repository root:

```bash
make setup
```

This copies `backend/.env.example` and `agent/.env.example` only when their `.env`
files are missing. Existing credentials and configuration are preserved. On macOS,
if `agent/.env` has no `LIVEKIT_NODE_IP`, setup detects the active interface and
appends its LAN IPv4 address. Chrome needs this address for media through Docker
Desktop; WebSocket signaling alone does not verify the audio connection.

Edit `agent/.env` and set your key:

```dotenv
GOOGLE_API_KEY=your_google_api_key
GEMINI_LIVE_MODEL=gemini-3.8-live
BACKEND_BASE_URL=http://host.docker.internal:8000
```

Keep the actual `.env` files private. The key stays in the Python worker and is
never sent to the browser. For testing without charges, verify your project's
free-tier eligibility and quota in AI Studio; the application does not select
your billing tier. See the [agent README](agent/README.md) for provider details.

Then start everything:

```bash
make up
```

The command runs the following steps in order:

1. Build the backend containers, install Composer dependencies, generate a missing
   Laravel application key, and apply pending migrations.
2. Seed the demo calendar without replacing existing reservations, generate Swagger,
   install npm dependencies, and build the browser assets.
3. Build and recreate LiveKit and its Python worker together, waiting for health checks.
4. Run a model-free smoke check for worker registration and room dispatch.

Services remain running in the background. The smoke check does not open a Gemini
conversation or verify microphone audio. An actual call requires the key.

| Page | URL |
| --- | --- |
| Voice demo | [http://localhost:8000/voice](http://localhost:8000/voice) |
| Swagger | [http://localhost:8000/api/documentation](http://localhost:8000/api/documentation) |
| Backend health | [http://localhost:8000/up](http://localhost:8000/up) |
| LiveKit signaling | `ws://127.0.0.1:7880` |

The backend defaults to port 8000. If you change `NGINX_PORT` in `backend/.env`,
update `BACKEND_BASE_URL` in `agent/.env` and use the corresponding browser URLs.

## Example: reserve a meeting by voice

1. Open the [voice demo](http://localhost:8000/voice), click **Start conversation**,
   and allow microphone access.
2. Say: “I'm in Argentina. What times are available on January 4, 2027?”
3. Choose one of the returned times and say: “I'd like that time, under the name
   Juan Demo.” Use fictional contact details.
4. The assistant reads back the name, full date, time, and timezone. Reply with an
   explicit “Yes, I confirm.” A correction or refusal must not create a booking.
5. Wait for the confirmed result and booking ID, for example `3`.
6. Verify that ID in Swagger's **GET bookings/{booking}**, or with:

   ```bash
   curl -H 'Accept: application/json' \
     http://localhost:8000/api/v1/internal/voice/bookings/3
   ```

Replace `3` with the ID actually returned. Choose a future date if the example
has passed. The assistant also speaks Spanish and matches your language. Use
an offered slot rather than assuming a particular time is still available.
For January 4, 2027, 09:30 in Los Angeles corresponds to 14:30 in Argentina;
the API returns the calendar timezone, while the voice agent converts it for you.

The record is saved in PostgreSQL with a simulated calendar event. No Google
Calendar event, invitation, or email is created. Each conversation allows one
confirmed booking and lasts up to three minutes. Retries within the conversation
reuse the operation's idempotency key. Booking lookup by arbitrary ID, cancellation,
and rescheduling are not exposed as voice tools yet.

## Everyday commands

| Command | Action |
| --- | --- |
| `make up` | Prepare and start both stacks, compile assets, and run the smoke check |
| `make down` | Stop both stacks while preserving the PostgreSQL volume |
| `make status` | Show containers and health for both stacks |
| `make logs` | Follow the Python agent and LiveKit logs; Ctrl+C leaves services running |
| `make smoke` | Verify agent registration and room dispatch without a model call |
| `make test` | Run Laravel, browser regression, and Python tests without paid model calls |
| `make backend-up` | Set up only the backend, including the calendar, Swagger, and assets |
| `make agent-up` | Rebuild and recreate both voice services |
| `make help` | Show available commands |

After editing `agent/.env`, run `make agent-up` and begin a new conversation.
After changing networks, update `LIVEKIT_NODE_IP` in `agent/.env` to the Mac's new
LAN IPv4 address, then run `make agent-up` so both voice containers are recreated.
If automatic detection is unavailable, set the address during initial setup:

```bash
make setup LIVEKIT_NODE_IP=192.168.1.50
```

Replace the example IP with your own. A value already in `agent/.env` is preserved;
edit it directly when needed. Media ports 7881/TCP and 7882/UDP bind to this LAN
address. Signaling and the backend bind to loopback. Use a trusted local network.
Other platforms and remote deployment require separate networking and TLS setup.

The scope and later stages are in [the project plan](backend/docs/plan.md).
