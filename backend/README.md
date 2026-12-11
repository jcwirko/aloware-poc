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

La configuración local está en `.env`. La base de datos usa PostgreSQL en el host
interno `postgres`, puerto `5432`. Los datos se conservan en un volumen de Docker.
La cola se ejecuta de forma síncrona por ahora y los correos se escriben en el log.

## Detener el proyecto

```bash
make down
```

Los datos de PostgreSQL se conservan al detener los contenedores.
