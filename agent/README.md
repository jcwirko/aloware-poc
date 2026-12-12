# Aloware local voice infrastructure

Python 3.13 and a self-hosted LiveKit server, running in Docker. This stage
registers the Python worker and supports a browser conversation using Gemini
Live through the direct Google plugin. The agent queries Laravel availability
and creates a demo reservation after verbal confirmation. Arbitrary booking
status lookup is a subsequent step.

## Start

Requirements: Docker Desktop with Docker Compose. No host Python installation
or LiveKit Cloud account is required. The connectivity smoke check needs no model
key; an actual voice conversation requires a Google Gemini Developer API key.

From `agent/`:

```bash
# macOS Wi-Fi: use the Mac's LAN address for browser media, not loopback.
export LIVEKIT_NODE_IP="$(ipconfig getifaddr en0)"
test -n "$LIVEKIT_NODE_IP" && docker compose up -d --build --wait
docker compose ps
docker compose logs -f agent
```

If `en0` is not your active interface, set `LIVEKIT_NODE_IP` to the IPv4
address of your Ethernet/Wi-Fi interface. Keep the export in the terminal used
for Compose commands, or save `LIVEKIT_NODE_IP=<your LAN IPv4>` in `agent/.env`.
Update it after changing networks. Without this setting the loopback-only
fallback remains available, but Chrome on macOS may fail media negotiation.

Both services should become healthy. The worker logs should include its
registration with LiveKit. Press Ctrl+C to stop following logs; containers keep
running.

## Verify

```bash
docker compose exec agent python --version
docker compose exec agent python -m pip check
docker compose exec agent python -m aloware_agent.smoke
```

The smoke check authenticates with LiveKit, creates a uniquely named temporary
room, dispatches `aloware-receptionist`, and waits up to 30 seconds for the agent
to join. It deletes only its own room afterwards. Success prints:

```text
PASS: Python agent registered, dispatched, and joined a LiveKit room
```

This verifies worker registration and a WebRTC room connection. Its explicit
`connectivity-check` dispatch never opens a model connection, even if a Google
key is configured. It does not test microphone audio, speech, model responses,
interruptions, or booking tools.

## Talk from the browser

1. Create a Gemini Developer API key in [Google AI Studio](https://aistudio.google.com/api-keys).
   Select a project with free-tier access to `gemini-3.8-live` and verify its
   available quota. Google offers free input/output for this Live model within
   the free-tier limits; account eligibility and quotas can vary. This code does
   not enable billing or fall back to a paid provider. Use fictional demo data;
   Google states that free-tier content can be used to improve its products.
2. Prepare the agent environment without overwriting an existing file:

   ```bash
   test -f .env || cp .env.example .env
   ```

   Set `GOOGLE_API_KEY` in `agent/.env`. Keep the key on the server.
3. Rebuild and recreate the agent to install the Google plugin and load the key:

   ```bash
   docker compose up -d --build --wait
   ```

4. Keep the Laravel backend running. From `backend/`, install and build browser
   assets with `npm ci && npm run build`.
5. Open [http://localhost:8000/voice](http://localhost:8000/voice), click
   **Start conversation**, and allow microphone access. Test speaking Spanish,
   interrupting a reply, muting, and ending the session.

Laravel creates a temporary room-scoped token and embeds explicit dispatch for
the Python agent. Python connects directly to Gemini using `GOOGLE_API_KEY`;
audio does not pass through Laravel. This uses the Gemini Developer API
(`vertexai=False`), not LiveKit Inference or Vertex AI. The code cannot determine
your Google billing tier; keep the selected project on the free tier when testing
without charges.

The worker enforces the three-minute duration sent by Laravel (and rejects any
dispatch outside a 1–600 second bound). Leaving the room or ending the model
session shuts down the job. The agent introduces itself as AI and checks actual
availability through Laravel. After reading back the details and receiving a new
spoken confirmation, it submits a reservation to Laravel's simulated provider.
Input/output transcripts are displayed only in the browser in this stage.

Run the model-free configuration, HTTP client, timezone, and tool tests:

```bash
docker compose exec agent python -m unittest discover -s tests -v
```

If the assistant leaves or fails to answer, inspect `docker compose logs --tail=100 agent`.
Common causes are a missing key, unavailable model, exhausted free-tier quota,
or a stopped worker. The connectivity smoke check should still pass without a
Google key. No voice-provider request was made as part of automated verification.

## Availability by voice

`get_availability(date, timezone)` calls the existing public Laravel endpoint
`POST /api/v1/internal/voice/availability` using a server-configured base URL.
The model supplies only the caller's ISO date and IANA timezone. It cannot
choose a backend URL, calendar, meeting duration, or write operation.

Docker Desktop reaches Laravel through `BACKEND_BASE_URL`, defaulting to
`http://host.docker.internal:8000`. Keep the backend running. Set a different
base URL in `agent/.env` if the backend is published elsewhere; do not use
`localhost:8000` inside the agent container, since that is its own network.
Recreate the worker after changing environment or Compose configuration:

```bash
docker compose up -d --no-deps --force-recreate agent
docker compose exec agent python -m unittest discover -s tests -v
```

The tool translates a caller's local day into the calendar days it overlaps in
`America/Los_Angeles`, fetches them, and returns only slots starting on the
requested local day, converted to the caller's timezone. It uses IANA timezone
rules, including daylight saving changes, not a fixed UTC offset. Historical
calendar days are skipped because Laravel rejects them and has no future slots
there. Laravel remains responsible for working hours, duration and conflicts.

Each HTTP request has a five-second timeout and the whole lookup is bounded to
15 seconds. Backend failures, rate limiting and malformed responses produce a
generic tool error with no partial slots or upstream diagnostics. An empty
successful result is distinct from an unavailable backend. Lookup completion
and failure are logged without contact data or raw backend response bodies.

Manual voice checks (require the configured Gemini key):

- Say “I'm in Argentina. What times are available on January 4, 2027?” The agent
  should call Laravel and offer two or three returned times in Argentina time.
- Change the requested day. The agent should perform a new lookup.
- Ask about a weekend. The agent should report no slots if Laravel returns none.
- Ask for a booking. It should ask for a name and read back the selection before
  submitting anything. Availability alone does not reserve a slot.
- Stop the backend and ask again. It should report that the lookup failed,
  without inventing availability or claiming the day is full.

These tests check tool behavior and real HTTP integration separately from
spoken audio; model decisions and audio timing still need a browser voice test.

## Booking by voice

The agent exposes two separate steps: `prepare_booking(contact_name, starts_at)`
and `create_booking(confirmation_id, confirmed)`. The first accepts only a slot
from the latest successful availability lookup, creates a server-owned UUID,
and returns the exact details to read back. A new user speech turn must occur
after preparation before a positive confirmation can submit a POST. The model
interprets that reply and must explicitly set `confirmed=true`; silence, a
question, or a correction is not approval. A declined proposal performs no write.

Corrections produce a new confirmation ID. Retrying the same prepared operation
keeps its UUID in the `Idempotency-Key` header. Only the name and selected start
are sent to `POST /api/v1/internal/voice/bookings`; email is not requested.
Laravel owns duration, working hours, conflict checks, and persistence. The
agent converts the validated response back to the caller's timezone and reports
confirmation only for a `confirmed` backend result with a booking ID/event ID.
This is a simulated calendar reservation stored in PostgreSQL: no Google Calendar
event, invitation, or email is created.

The HTTP request has a five-second socket timeout and the tool waits at most
eight seconds. Once approved, an in-flight POST survives a tool interruption;
repeated calls share it. An interrupted wait or lost/malformed response must not
be reported as cancellation or failure. Retry the same confirmation ID to retrieve
the result, without changing the name or time. An unresolved operation blocks
replacement; a confirmed result is cached and the conversation permits one
successful reservation. Cancellation or rescheduling after submission is not
implemented. Confirmation state is in memory for this conversation; after a
worker restart or session end, inspect backend records before attempting an
uncertain operation again.

Restart the worker with `docker compose up -d --no-deps --force-recreate agent`
and start a new browser conversation. Ask for a future day and your timezone,
choose one of the returned slots, give a fictional name, and approve the read-back.
The agent should report the ID. Verify it at
`http://localhost:8000/api/v1/internal/voice/bookings/<id>` or in Swagger.
Also test declining, correcting the selected slot before confirming, and repeating
the confirmation: they should respectively create zero, only the corrected, and
only one reservation. The three-minute conversation limit still applies.

Tests include HTTP contract errors, new-turn confirmation, corrections, replay,
and interruption of an in-flight write. They make no paid model calls. The full
spoken path, including correct interpretation of approval, needs manual testing
from Chrome with the configured voice provider.

## Local addresses

| Purpose | Address |
| --- | --- |
| LiveKit HTTP and WebSocket signaling | `http://127.0.0.1:7880` / `ws://127.0.0.1:7880` |
| WebRTC TCP fallback | `${LIVEKIT_NODE_IP}:7881` |
| WebRTC UDP | `${LIVEKIT_NODE_IP}:7882` |
| Python worker readiness | `http://127.0.0.1:8081/`, inside the shared container network only |

LiveKit runs in development mode with the public example credentials `devkey`
and `secret`. Signaling stays on loopback; the two media ports bind to the
selected LAN address and are reachable from that network. Use a trusted local
network for this development setup, not a hosted environment.
The worker readiness endpoint reports success after registration
with LiveKit, with the SDK's short reconnect grace period.

The agent shares LiveKit's network namespace (`network_mode: service:livekit`).
The worker uses shared loopback for signaling and LiveKit retains internal ICE
candidates for its media connection. Chrome uses the Mac's advertised LAN IP,
forwarded through Docker's published media ports. A successful WebSocket connection
alone does not verify this media path. This configuration targets a browser on
this machine; remote deployment needs different networking and TLS configuration.

After changing `LIVEKIT_NODE_IP` or the LiveKit configuration, recreate both
services and verify worker connectivity:

```bash
docker compose up -d --force-recreate --wait && docker compose exec agent python -m aloware_agent.smoke
```

Reload `/voice` and start a new conversation to verify Chrome's media path.
`could not establish pc connection` means media negotiation failed; a later
`departure timeout` is room cleanup, not the original failure.

## Development and lifecycle

Source is mounted read-only into the worker. The SDK `dev` command watches
changes and reloads the worker. Rebuild when changing dependencies:

```bash
docker compose up -d --build --wait
```

If LiveKit is recreated, recreate the worker too because it shares the server's
network namespace:

```bash
docker compose up -d --force-recreate --wait
```

Stop both voice services:

```bash
docker compose down
```

Laravel remains in the independent `backend/` Compose project. No application
data is stored by these voice services yet.

## Versions and references

- Python image: `python:3.13-slim-bookworm`.
- LiveKit Server: `v1.14.0`.
- LiveKit Agents and Google plugin: `1.9.2`; LiveKit API client: `2.0.1`.
- Direct SDK dependencies are listed in `requirements.txt`. The Docker build
  installs the fully pinned dependency set from `requirements.lock`, resolved
  for Python 3.13 on Linux ARM64 (Docker Desktop on Apple Silicon).
- To refresh the lock with uv, run from the repository root:

  ```bash
  uv pip compile agent/requirements.txt --python-version 3.13 \
    --python-platform aarch64-unknown-linux-gnu --output-file agent/requirements.lock
  ```

- [LiveKit local development](https://docs.livekit.io/transport/self-hosting/local/).
- [LiveKit Agents SDK](https://github.com/livekit/agents/tree/livekit-agents%401.9.2).
- [LiveKit networking](https://docs.livekit.io/transport/self-hosting/ports-firewall/).
- [Gemini Live plugin](https://docs.livekit.io/agents/models/realtime/gemini/).
- [Gemini API pricing and free tier](https://ai.google.dev/gemini-api/docs/pricing).
