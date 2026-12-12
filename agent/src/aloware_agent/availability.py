"""Read Laravel availability and present its slots in the caller's timezone."""

import asyncio
import json
import logging
import urllib.error
import urllib.request
from collections.abc import Callable
from datetime import UTC, date as Date, datetime, time, timedelta
from http.client import HTTPException
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError

logger = logging.getLogger(__name__)
CALENDAR_TIMEZONE = "America/Los_Angeles"
MAX_RESPONSE_BYTES = 1024 * 1024


class AvailabilityBackendError(Exception):
    """An upstream failure whose details must not reach the model."""


def _error(code: str) -> dict:
    messages = {
        "invalid_date": "Ask for a valid current or future date in YYYY-MM-DD format.",
        "invalid_timezone": "Ask for the caller's timezone and use an IANA timezone name.",
        "backend_unavailable": "Availability could not be checked. Do not invent slots or say the day is full. Ask the caller to try again.",
    }
    return {"status": "error", "code": code, "message": messages[code], "slots": []}


class AvailabilityClient:
    def __init__(self, base_url: str, *, now: Callable[[], datetime] | None = None) -> None:
        # Configuration is server-owned; the model can never choose a URL.
        self._url = base_url.rstrip("/") + "/api/v1/internal/voice/availability"
        self._now = now or (lambda: datetime.now(UTC))

    async def get_availability(self, date: str, timezone: str) -> dict:
        try:
            day = Date.fromisoformat(date)
            if day.isoformat() != date:
                return _error("invalid_date")
            next_day = day + timedelta(days=1)
        except (TypeError, ValueError, OverflowError):
            return _error("invalid_date")
        try:
            caller_zone = ZoneInfo(timezone)
        except (TypeError, ValueError, ZoneInfoNotFoundError):
            return _error("invalid_timezone")

        now = self._now()
        if day < now.astimezone(caller_zone).date():
            return _error("invalid_date")
        calendar_zone = ZoneInfo(CALENDAR_TIMEZONE)
        first = datetime.combine(day, time.min, caller_zone).astimezone(calendar_zone).date()
        last = (datetime.combine(next_day, time.min, caller_zone).astimezone(UTC) - timedelta(microseconds=1)).astimezone(calendar_zone).date()
        today = now.astimezone(calendar_zone).date()
        first = max(first, today)
        if last < first:
            return _error("invalid_date")

        slots = {}
        duration = None
        try:
            # A local day can span multiple calendar days; never expose partial
            # availability if one request fails. This tool performs no writes.
            async with asyncio.timeout(15):
                for offset in range((last - first).days + 1):
                    calendar_day = (first + timedelta(days=offset)).isoformat()
                    data = await self._request_date(calendar_day)
                    if duration is not None and duration != data["duration_minutes"]:
                        raise AvailabilityBackendError("Inconsistent availability")
                    duration = data["duration_minutes"]
                    for slot in data["slots"]:
                        start = datetime.fromisoformat(slot["starts_at"]).astimezone(caller_zone)
                        end = datetime.fromisoformat(slot["ends_at"]).astimezone(caller_zone)
                        if start.date() == day:
                            slots[start.astimezone(UTC)] = {"starts_at": start.isoformat(), "ends_at": end.isoformat()}
        except (AvailabilityBackendError, TimeoutError):
            logger.warning("Availability lookup failed; no slots returned")
            return _error("backend_unavailable")

        logger.info("Availability lookup completed", extra={"slot_count": len(slots)})
        return {
            "status": "ok",
            "date": date,
            "timezone": timezone,
            "calendar_timezone": CALENDAR_TIMEZONE,
            "duration_minutes": duration,
            "slots": [slots[start] for start in sorted(slots)],
        }

    async def _request_date(self, date: str) -> dict:
        return await asyncio.to_thread(self._fetch_date, date)

    def _fetch_date(self, date: str) -> dict:
        try:
            request = urllib.request.Request(
                self._url,
                data=json.dumps({"date": date}).encode(),
                headers={"Content-Type": "application/json", "Accept": "application/json"},
                method="POST",
            )
            with urllib.request.urlopen(request, timeout=5) as response:
                raw = response.read(MAX_RESPONSE_BYTES + 1)
                if response.status != 200 or len(raw) > MAX_RESPONSE_BYTES:
                    raise ValueError("Invalid availability response")
            payload = json.loads(raw)
            data = payload["data"]
            self._validate(data, date)
            return data
        except (OSError, HTTPException, urllib.error.URLError, ValueError, KeyError, TypeError, OverflowError):
            raise AvailabilityBackendError("Availability backend is unavailable") from None

    @staticmethod
    def _validate(data: dict, date: str) -> None:
        if not isinstance(data, dict) or data.get("date") != date or data.get("timezone") != CALENDAR_TIMEZONE:
            raise ValueError("Invalid calendar response")
        duration = data.get("duration_minutes")
        if type(duration) is not int or not 1 <= duration <= 1440 or not isinstance(data.get("slots"), list):
            raise ValueError("Invalid availability response")
        zone = ZoneInfo(CALENDAR_TIMEZONE)
        for slot in data["slots"]:
            start = datetime.fromisoformat(slot["starts_at"])
            end = datetime.fromisoformat(slot["ends_at"])
            if (
                start.tzinfo is None or end.tzinfo is None
                or start.astimezone(zone).date().isoformat() != date
                or end.astimezone(UTC) - start.astimezone(UTC) != timedelta(minutes=duration)
            ):
                raise ValueError("Invalid slot response")
