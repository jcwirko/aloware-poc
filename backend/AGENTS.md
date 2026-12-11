# Aloware — POC de agente de voz

## Objetivo

Construir una demo de un recepcionista comercial que consulta disponibilidad y
reserva reuniones. El alcance y las etapas están en `docs/plan.md`; leerlo antes
de implementar funcionalidades.

## Responsabilidades

- Laravel: reglas de negocio, disponibilidad, reservas, integración con Google
  Calendar, credenciales e historial.
- Python + LiveKit Agents: conversación de voz y herramientas que llaman a Laravel
  por HTTP autenticado. Este servicio se incorporará en una etapa posterior.
- PostgreSQL: persistencia del backend.

El audio no pasa por Laravel. Las credenciales permanecen en el servidor. No usar
Retell. Los endpoints del plan son propuestas, no funcionalidades implementadas.

## Entorno local

Laravel 13 y PHP 8.5, con Nginx y PostgreSQL 17 en Docker Compose.

Desde `backend/`:

```bash
make up
make down
```

`make up` prepara `.env` si falta, construye las imágenes, instala las dependencias
de Composer, genera la clave si falta, aplica las migraciones pendientes y levanta
los servicios. `make down` los detiene sin borrar el volumen de PostgreSQL.

Ejecutar PHP, Artisan, Composer y las pruebas dentro del servicio `php`, mediante
`docker compose exec php ...`. No ejecutarlos en el host. Las pruebas existentes
usan SQLite en memoria (`phpunit.xml`). La cola usa `sync` por ahora; incorporar
un worker cuando se implemente el procesamiento en segundo plano.

## Forma de trabajo

- Mantener los cambios pequeños y avanzar por las etapas del plan.
- Aclarar contratos de endpoints y reglas de negocio que no estén definidos antes
  de implementar. No inventar funcionalidades.
- Leer `.ai/rules/index.md` y las reglas que correspondan a los archivos en alcance.
- Respetar la arquitectura y las convenciones existentes. Consultar las skills
  relevantes en `.agents/` cuando se trabaje en su dominio.
- Confirmar las versiones instaladas antes de usar APIs de dependencias.
- Agregar pruebas acordes al comportamiento que se implemente y ejecutar solo
  las comprobaciones pertinentes al cambio, dentro del contenedor.
- No agregar comandos de Make, servicios, dependencias ni herramientas sin una
  necesidad concreta. El Makefile solo contempla levantar y detener el proyecto.
- No ejecutar `php artisan boost:update` ni `boost:install`: regeneran instrucciones.
- No guardar secretos en el repositorio ni incluirlos en logs o respuestas.
