# Aloware voice agent POC

| Component | Responsibility | Setup |
| --- | --- | --- |
| `backend/` | Laravel API, availability, bookings, and PostgreSQL | [Backend README](backend/README.md) |
| `agent/` | Python 3.13 worker and local self-hosted LiveKit | [Agent README](agent/README.md) |

The implementation stages and product scope are in [the plan](backend/docs/plan.md).

Start the backend from `backend/` with `make up`. Start voice infrastructure
from `agent/`:

```bash
# macOS Wi-Fi; use the active interface's IPv4 address for browser audio.
export LIVEKIT_NODE_IP="$(ipconfig getifaddr en0)"
test -n "$LIVEKIT_NODE_IP" && docker compose up -d --build --wait
docker compose exec agent python -m aloware_agent.smoke
```

The model-free smoke check verifies registration and room dispatch. For an actual
conversation, configure the Google Gemini free-tier key in `agent/.env` as
described in the agent README, then open the browser demo. The agent queries
Laravel availability, converts slots to the caller's timezone, and creates one
simulated calendar reservation after reading back the details and receiving
verbal confirmation. Booking status lookup by arbitrary ID is not connected yet.

- [Laravel API](http://localhost:8000).
- [Swagger](http://localhost:8000/api/documentation).
- [Browser voice demo](http://localhost:8000/voice).
- Local LiveKit WebSocket: `ws://127.0.0.1:7880`.
