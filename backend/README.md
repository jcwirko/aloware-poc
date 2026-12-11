# Aloware — POC de agente de voz

Backend Laravel para consultar horarios y reservar reuniones en Google Calendar.
El agente de voz con Python y LiveKit se integrará en las siguientes etapas.

El alcance completo está en [el plan](docs/plan.md).

## Levantar el proyecto

Requisitos: Docker con Docker Compose v2 y Make.

Desde esta carpeta (`backend/`):

```bash
make up
```

El comando prepara `.env` si falta, construye las imágenes, instala las
dependencias, genera la clave de Laravel si falta y aplica las migraciones
pendientes. Después deja PHP, Nginx y PostgreSQL ejecutándose en segundo plano.

- Aplicación: [http://localhost:8000](http://localhost:8000).
- Health check: [http://localhost:8000/up](http://localhost:8000/up).
- Swagger API documentation: [http://localhost:8000/api/documentation](http://localhost:8000/api/documentation).

La configuración local está en `.env`. La base de datos usa PostgreSQL en el host
interno `postgres`, puerto `5432`. Los datos se conservan en un volumen de Docker.
La cola se ejecuta de forma síncrona por ahora y los correos se escriben en el log.

## Detener el proyecto

```bash
make down
```

Los datos de PostgreSQL se conservan al detener los contenedores.

## Create a simulated booking

Apply pending migrations before using the booking endpoint:

```bash
docker compose exec php php artisan migrate
docker compose exec php php artisan db:seed --class=CalendarConnectionSeeder
docker compose exec php php artisan l5-swagger:generate
```

Use [Swagger](http://localhost:8000/api/documentation) to query availability,
then submit a selected slot to `POST /api/v1/internal/voice/bookings`:

```bash
curl -X POST http://localhost:8000/api/v1/internal/voice/bookings \
  -H 'Accept: application/json' \
  -H 'Content-Type: application/json' \
  -H 'Idempotency-Key: 94579d5a-a414-4bcd-a0f5-10274d342f90' \
  -d '{"contact_name":"Juan Blariza","starts_at":"2027-01-04T10:00:00-08:00"}'
```

Choose a future date and a free slot from availability. Email (`contact_email`)
is optional. The server fixes the calendar, timezone and 30-minute duration.
No authentication is required for this POC. Confirm the selection with the
caller before sending the booking request.

The endpoint returns `201` for a new confirmed simulated booking, `200` for an
identical replay, `409` for conflicting key reuse or an occupied slot, and `422`
for invalid input. Reuse the same UUID for retries; use a new UUID for a new
operation. A calendar row lock serializes local bookings in PostgreSQL. The
simulator creates no external event; Google Calendar integration is a later stage.

## Check a booking status

Use the ID returned when creating a booking:

```bash
curl -H 'Accept: application/json' \
  http://localhost:8000/api/v1/internal/voice/bookings/2
```

This public, read-only endpoint returns `200` with `data.id`, `data.status`,
`data.starts_at`, `data.ends_at`, `data.timezone`, and `data.event_id`. Contact
details and the idempotency key are never returned. It returns `404` when the
booking is missing or belongs to a different calendar. It shares the existing
limit of 60 API requests per IP per minute (`429`).

The status is the stored outcome (`pending`, `confirmed`, `failed`, or `unknown`);
reading it does not create an event, retry an operation, or query Google Calendar.
If the creation response was lost before its ID was received, retry the POST
with the same `Idempotency-Key` to recover the original operation.

## Browser voice demo

Open [the voice demo](http://localhost:8000/voice). The page uses the local
LiveKit server and the Python agent with Gemini Live through the direct Google
plugin. Configure the agent first using [its setup guide](../agent/README.md).

Build the browser assets after installing dependencies:

```bash
npm ci
npm run build
```

`POST /api/v1/demo/sessions` creates a unique room-scoped participant token with
a five-minute join lifetime and server-selected agent dispatch. The browser can
publish only microphone audio; it receives no provider key or signing secret.
The token endpoint shares the existing API rate limit and responds with `503`
when the voice demo is disabled or misconfigured. Its credentials response is
marked `Cache-Control: no-store, private`.

Local development uses LiveKit's public `devkey` / `secret` example credentials.
For other environments configure `LIVEKIT_PUBLIC_URL`, `LIVEKIT_API_KEY`,
`LIVEKIT_API_SECRET`, and `VOICE_DEMO_ENABLED` explicitly with matching server
configuration. This public POC is intended for local use.

The page supports starting/stopping, muting, provider-generated transcripts,
and agent state updates. The worker ends each voice session after three minutes,
including when the browser timer is disabled. Microphone access requires localhost
or HTTPS. Transcripts are displayed in memory and are not persisted yet. Booking
tools are not connected to the voice agent at this stage.

Run the tests inside Docker:

```bash
docker compose exec php php artisan test
```
