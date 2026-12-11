# Aloware local voice infrastructure

Python 3.13 and a self-hosted LiveKit server, running in Docker. This stage
registers the Python worker and supports a browser conversation using Gemini
Live through the direct Google plugin. Laravel booking tools are a subsequent step.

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
session shuts down the job. The agent introduces itself as AI and does not claim
to check availability or make reservations: those tools are not connected yet.
Input/output transcripts are displayed only in the browser in this stage.

Run the model-free configuration tests:

```bash
docker compose exec agent python -m unittest discover -s tests -v
```

If the assistant leaves or fails to answer, inspect `docker compose logs --tail=100 agent`.
Common causes are a missing key, unavailable model, exhausted free-tier quota,
or a stopped worker. The connectivity smoke check should still pass without a
Google key. No voice-provider request was made as part of automated verification.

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
