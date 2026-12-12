# Plan de POC: agente de voz con Laravel y LiveKit

**Fecha:** 9 de diciembre de 2026.

## Confirmed POC decisions

- Voice infrastructure uses Python 3.13 and self-hosted LiveKit in the separate
  `agent/` Docker Compose project. The first voice step verifies worker
  registration and explicit room dispatch without an AI provider. Model-backed
  audio and the browser interface are subsequent steps.
- The browser voice demo at `/voice` uses Gemini Live (`gemini-3.8-live`) through
  the direct Google plugin with a server-side `GOOGLE_API_KEY`. The initial
  provider choice prioritizes Google's available free-tier quota; the application
  does not enable billing or use LiveKit Cloud Inference. The actual Google
  project must have eligible quota; a paid project is still billed by Google.
- `POST /api/v1/demo/sessions` creates ephemeral, unpersisted room credentials.
  It accepts no client configuration and returns a five-minute participant JWT
  scoped to one unique room and microphone publishing, with explicit agent
  dispatch. The worker enforces the server-selected three-minute conversation
  limit. No booking tools or transcript persistence are connected in this stage.
- Public Laravel endpoints; no Sanctum, login, or Bearer tokens.
- The agent asks only for the contact name when booking. Email is optional.
- Server-selected demo calendar: `Aloware Demo`, using the simulated provider.
- Schedule and timezone are configured in `config/booking.php`: Monday through
  Friday, 09:00–18:00, 30-minute meetings, `America/Los_Angeles`.
- Availability returns only future slots with their Pacific UTC offset. Stored
  booking timestamps remain UTC. Pending, confirmed, and uncertain (`unknown`)
  bookings block intersecting slots; failed bookings do not.
- `POST /api/v1/internal/voice/availability` accepts a required `date` in
  `YYYY-MM-DD` format, today or later in Pacific Time. It returns `200` with
  `data.date`, `data.timezone`, `data.duration_minutes`, and `data.slots`.
  Each slot has `starts_at` and `ends_at`. Non-working or fully booked days
  return an empty list. Invalid dates return `422`; a missing configured
  calendar returns `404`; the existing rate limit returns `429`.
- Availability is read-only and never returns stored contact details.
- `POST /api/v1/internal/voice/bookings` accepts `contact_name`, `starts_at`
  (ISO 8601 with an explicit offset or Z), and optional `contact_email`. The
  required `Idempotency-Key` header is a UUID. It returns `201` for a new
  simulated confirmed booking, `200` for the same operation, `409` for changed
  key reuse or an occupied slot, and `422` for invalid input. The response
  exposes only `id`, `status`, `starts_at`, `ends_at`, `timezone`, and `event_id`.
  Idempotent replays remain valid after the original start time. Booking
  instants are stored in UTC. A PostgreSQL calendar row lock serializes local
  writes; the existing unique constraint protects operation keys per calendar.
  The deterministic simulated provider has no external side effects and runs
  in the local transaction. Real calendar writes must run outside it in stage 4.
- `GET /api/v1/internal/voice/bookings/{booking}` returns the current stored
  outcome for an ID in the server-selected calendar. It uses the same six-field
  response as booking creation and never returns contact details or credentials.
  Missing or out-of-calendar IDs return `404`; the shared rate limit returns
  `429`. The endpoint is read-only and does not reconcile external events.
  If the creation response was lost before receiving an ID, replay the POST with
  the same idempotency key first.

## Objetivo

Construir una demo para mostrar a Tito y Sohrab: un recepcionista comercial que conversa por voz, consulta horarios y crea una reunión real en un calendario de prueba. Mostrar ejecución de herramientas, correcciones durante la conversación, manejo de errores y trazabilidad. No requiere Retell.

Decisiones iniciales propuestas: una empresa ficticia, un calendario de Google, reuniones de 30 minutos, una zona horaria explícita por calendario y pruebas desde el navegador. Las fechas relativas se resuelven usando esa zona horaria; se almacenan instantes en UTC. La telefonía entra después de completar el flujo web.

## Arquitectura y responsabilidades

| Componente | Responsabilidad |
| --- | --- |
| Laravel | Reglas de negocio, disponibilidad, reservas, conexión a Google Calendar, credenciales, historial y trabajos posteriores a la llamada. |
| Python + LiveKit Agents | Sesión de voz, conexión al modelo, instrucciones, turnos, interrupciones y herramientas que llaman a Laravel. |
| LiveKit Server o Cloud | Transporte de audio en tiempo real y salas. Es distinto del proceso Python que ejecuta el agente. |
| Proveedor de IA | Entender la conversación y producir respuestas de voz. Elegir un modelo de voz en tiempo real al implementar. |
| Interfaz web | Iniciar/finalizar una sesión, micrófono, transcripción y registro de acciones. |
| PostgreSQL | Configuraciones, contactos de prueba, sesiones, operaciones y reservas. |
| Google Calendar | Calendario externo donde se verifica la creación de la reunión. |

La interfaz obtiene una sesión de prueba autorizada y un token de sala de corta duración desde un endpoint servidor. Las claves del proveedor de IA y de LiveKit permanecen en el servidor. Python calls the public Laravel POC endpoints over HTTP; el audio no pasa por Laravel. Google Calendar se integra únicamente con Laravel.

```mermaid
flowchart TD
U["Navegador: voz y transcripción"] <-->|"Audio"| L["LiveKit"]
L <--> P["Agente Python"]
P <--> M["Modelo de voz"]
P <-->|"Herramientas por HTTP"| B["Laravel API"]
B <--> D["PostgreSQL"]
B <--> C["Google Calendar"]
```

Laravel encaja con tu experiencia y demuestra integración con una aplicación de negocio. Python y LiveKit se alinean con el runtime descrito en la vacante. Para esta POC, un panel pequeño servido por Laravel evita mantener una tercera aplicación. Next.js puede incorporarse si luego se busca demostrar también el stack del panel de Aloware.

## Experiencia que debe resolver

1. El usuario inicia la sesión desde el navegador.
2. El agente se identifica como asistente virtual y pregunta qué necesita.
3. Responde preguntas usando una ficha pequeña y controlada de la empresa.
4. Recoge nombre, motivo y datos necesarios para la reunión; confirma verbalmente los datos ambiguos.
5. Consulta horarios a Laravel y ofrece dos o tres opciones concretas.
6. El usuario puede corregir la fecha u horario antes de confirmar.
7. El agente repite fecha, hora y zona horaria y pide confirmación.
8. Laravel crea la reserva y verifica el evento externo.
9. El agente comunica el resultado real: confirmada, no disponible, pendiente o fallida.
10. La sesión deja una transcripción, registro de herramientas y resultado estructurado.

Ejemplo: «Mañana a las diez… perdón, mejor a las quince». El agente actualiza la selección y pide confirmar las quince. No crea la reserva anterior. En la primera versión, modificar o cancelar una reserva ya confirmada queda fuera de alcance.

## API interna propuesta

Son contratos del proyecto, no endpoints existentes de LiveKit.

| Método y ruta | Consumidor y función |
| --- | --- |
| **POST** `/api/demo/sessions` | Interfaz: autorizar la sesión y generar acceso limitado a una sala. |
| **GET** `/api/internal/voice/sessions/{id}/config` | Python: obtener instrucciones y configuración de la empresa asociada a la sesión. |
| **POST** `/api/v1/internal/voice/availability` | Python: solicitar horarios para una fecha, duración y zona horaria. |
| **POST** `/api/internal/voice/bookings` | Python: crear una reserva ya confirmada verbalmente. |
| **GET** `/api/internal/voice/bookings/{id}` | Python: consultar el estado tras una espera o resultado incierto. |
| **POST** `/api/internal/voice/sessions/{id}/events` | Python: registrar acciones, errores y transcripción, con IDs para deduplicar. |
| **POST** `/api/internal/voice/sessions/{id}/complete` | Python: cerrar la sesión y solicitar procesamiento posterior. |

Herramientas del agente: `get_availability`, `create_booking` y `get_booking_status`. Laravel devuelve datos y estados estructurados. El modelo nunca genera SQL ni maneja credenciales del calendario.

La configuración del servidor fija empresa y calendario. Esos identificadores no se aceptan libremente desde argumentos que invente el modelo. La reserva lleva un `Idempotency-Key` estable por operación lógica; cambiar a otro horario confirmado crea una operación nueva.

## Persistencia mínima

| Tabla | Qué guarda |
| --- | --- |
| `agent_configs` | Instrucciones, ficha de la empresa y versión de configuración. |
| `calendar_connections` | Calendario, zona horaria y credenciales cifradas de la integración. |
| `contacts` | Datos confirmados del contacto de prueba. |
| `voice_sessions` | Sala, versión de configuración, inicio, fin y resultado. |
| `voice_events` | Transcripción, herramientas, tiempos y errores con correlación por sesión. |
| `bookings` | Horario, estado, clave de idempotencia y `event_id` externo. |

No hace falta almacenar audio para la primera demo. La transcripción y el registro de herramientas alcanzan para explicar qué ocurrió.

## Consistencia y calendario

Google Calendar se conectará mediante OAuth a una cuenta y un calendario de pruebas. Laravel conserva y renueva las credenciales en el servidor. La aplicación calcula horarios disponibles combinando ocupación externa, horario comercial, duración y reservas locales pendientes o confirmadas.

Estados propuestos: `pending`, `confirmed`, `failed` y `unknown`. `unknown` significa que una petición pudo completarse externamente, pero todavía no se pudo verificar. No se informa como confirmada.

### Secuencia de escritura

1. Validar argumentos y comprobar la clave de idempotencia. Misma clave y mismo contenido devuelve la operación existente; misma clave con otro contenido se rechaza.
2. Bajo un bloqueo breve por calendario, comprobar conflictos locales y crear una reserva `pending`. Otras solicitudes de nuestra aplicación también consideran ocupados esos intervalos.
3. Fuera de la transacción local, volver a consultar ocupación externa y crear el evento con un ID estable y compatible con Google Calendar, derivado de la reserva.
4. Si se verifica el evento, marcar `confirmed` y devolver su identificador.
5. Ante timeout después de enviar la creación, consultar ese ID antes de reintentar. Si sigue incierto, marcar `unknown` y reconciliar mediante un trabajo posterior.
6. Si hay un rechazo definitivo o conflicto, marcar `failed` y ofrecer otra opción cuando corresponda.

Una transacción SQL no incluye Google Calendar. Consultar disponibilidad y crear un evento tampoco forma una reserva atómica externa. El bloqueo local protege las reservas de nuestra aplicación; no impide que alguien agregue manualmente un evento en Google al mismo tiempo. Para la POC se usará un calendario dedicado. La reconciliación detectará conflictos externos y los dejará visibles.

Las consultas y la creación deben devolver su resultado durante la conversación, con tiempos máximos de espera. Resúmenes, notificaciones y reconciliación van a trabajos en segundo plano. El resumen posterior nunca cambia por sí solo el estado real de una reserva.

## Etapas de implementación

Current integration: the Python agent exposes `get_availability`, converts the
caller's requested day/timezone to the calendar's dates, and returns actual slots
in the caller's timezone. `prepare_booking` validates the name and selected slot
and returns a read-back. `create_booking` requires positive confirmation after a
new user speech turn, then calls Laravel with a stable idempotency UUID. Corrections
invalidate the earlier proposal; uncertain results preserve their UUID and block
replacement. One confirmed simulated reservation is allowed per conversation.
Booking status lookup by arbitrary ID remains pending. Availability alone does
not reserve a slot. Real Google Calendar integration is still a later stage.

| Etapa | Trabajo | Criterio para completarla |
| --- | --- | --- |
| 1. Contratos y backend | Laravel project, schema, public POC API, and simulated calendar provider. | Se pueden consultar horarios y crear una única reserva idempotente mediante HTTP. |
| 2. Voz mínima | Agente Python, LiveKit y modelo de voz; entrada desde navegador. | Se puede conversar e interrumpir al agente sin conectar aún reservas. |
| 3. Flujo integrado | Registrar herramientas que llaman a Laravel. | La conversación consulta horarios y persiste una reserva con confirmación explícita. |
| 4. Calendario real | OAuth, consulta de ocupación, creación y verificación de eventos. | La reunión aparece una sola vez en el calendario de pruebas. |
| 5. Errores y observabilidad | Estados inciertos, reintentos seguros, registro y pruebas. | Una falla de red no produce una falsa confirmación ni dos eventos. |
| 6. Panel y entrega | Lista de sesiones, transcripción, acciones y README. | Se puede reconstruir lo ocurrido y ejecutar la demo con instrucciones documentadas. |
| 7. Telefonía opcional | Twilio/SIP conectado al mismo agente. | Una llamada entrante completa el mismo flujo desde un teléfono. |

Estimación orientativa: 6–9 jornadas enfocadas para el flujo web completo, según familiaridad con Python y configuración de cuentas. Telefonía: 1–2 jornadas adicionales si los recursos ya están disponibles. Son rangos de planificación, no compromisos de entrega.

El primer hito visible es conversar desde el navegador y reservar mediante el proveedor simulado; el hito que se envía a Tito debe incluir el calendario real y pruebas del flujo.

## Pruebas y medidas que aportan evidencia

### Laravel

- Dos peticiones con la misma operación crean una sola reserva y un solo evento externo.
- Dos solicitudes concurrentes de nuestra aplicación no reservan el mismo intervalo.
- Timeout tras crear externamente: reconciliar sin duplicar.
- Horario ocupado, fecha pasada, límites comerciales y conversión de zona horaria.
- Una sesión no puede consultar ni reservar en un calendario distinto del autorizado.

### Agente y experiencia de voz

- Consulta, confirmación y reserva exitosa.
- Corrección del horario antes de confirmar.
- Negativa a confirmar: no se ejecuta la escritura.
- Backend lento o caído: no inventa disponibilidad ni confirma éxito.
- Interrupción mientras habla: deja de hablar y utiliza la corrección.
- Pregunta fuera de la ficha de la empresa: reconoce que no tiene esa información.

Las pruebas de texto o herramientas no verifican por sí solas las interrupciones de audio. Hacer pruebas de voz reales y registrar por separado sus resultados. Una interrupción de audio tampoco debe asumirse como cancelación de una escritura ya enviada: consultar su estado.

Medir tiempo desde fin de habla hasta primer audio de respuesta, duración de cada herramienta, cantidad de reservas correctas y errores por escenario. Registrar muestra, configuración y entorno. Presentar resultados medidos; no prometer una latencia antes de probar.

## Alcance posterior

Una vez que la demo funcione: transferencia real a humano, cancelación y reprogramación, múltiples empresas, panel Next.js, configuración versionada con publicación, RAG sobre documentos y MCP para descubrir herramientas. Ninguno es necesario para completar la primera reserva por voz.

The project uses two application services. LiveKit is additional infrastructure
and runs locally in Docker, matching the self-hosted approach in the job
description. Retell is not used. Models, telephony, and hosting can incur costs
even when the libraries are free.

## Entrega para Tito y Sohrab

- Repositorio con backend y agente separados, configuración de ejemplo sin secretos y pasos reproducibles.
- Video de 3–5 minutos: conversación, corrección de horario, evento en calendario y falla controlada.
- Diagrama de arquitectura y explicación breve de las decisiones.
- Resultados de pruebas y mediciones, más limitaciones conocidas.

**Mensaje una vez construido:**

> «Armé una POC con Python y LiveKit para la voz, integrada con un backend Laravel que consulta y reserva en Google Calendar. Maneja correcciones, registra las herramientas ejecutadas y evita duplicar reservas ante reintentos. Te comparto una demo y el repositorio para que Sohrab pueda ver cómo lo implementé».

## Referencias verificadas

- [Vacante](https://aloware-careers.vercel.app/jobs/AI%20Engineer%2C%20Realtime%20Voice%20Agent%20Platform)
- [LiveKit Agents](https://docs.livekit.io/agents/)
- [Laravel: trabajos y transacciones](https://laravel.com/docs/queues#jobs-and-database-transactions)
- [Google Calendar: crear eventos e IDs propios](https://developers.google.com/workspace/calendar/api/guides/create-events)
- [Google Calendar: consulta de ocupación](https://developers.google.com/workspace/calendar/api/v3/reference/freebusy/query)
