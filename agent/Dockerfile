FROM python:3.13-slim-bookworm

ENV PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1 \
    PYTHONPATH=/app/src

WORKDIR /app

COPY requirements.lock ./
RUN pip install --no-cache-dir -r requirements.lock \
    && pip check \
    && useradd --create-home --uid 10001 agent

COPY --chown=agent:agent src/ ./src/

USER agent

CMD ["python", "-m", "aloware_agent", "dev"]
