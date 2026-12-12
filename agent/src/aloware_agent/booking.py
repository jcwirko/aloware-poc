"""Confirmed booking operations against Laravel's simulated calendar."""

import asyncio
import json
import logging
import urllib.error
import urllib.request
from dataclasses import dataclass
from datetime import UTC, datetime
from http.client import HTTPException
from uuid import UUID, uuid4
from zoneinfo import ZoneInfo

from aloware_agent.availability import CALENDAR_TIMEZONE, MAX_RESPONSE_BYTES

logger = logging.getLogger(__name__)


def _outcome(status: str, message: str) -> dict:
    return {"status": status, "message": message}


def _unknown() -> dict:
    return _outcome("unknown", "The booking outcome is uncertain. Do not claim success, failure, or cancellation. Retry the same confirmation_id; never create a replacement operation until resolved.")


def _instant(value: str) -> datetime:
    parsed = datetime.fromisoformat(value)
    if parsed.tzinfo is None:
        raise ValueError("An explicit UTC offset is required")
    return parsed.astimezone(UTC)


class BookingClient:
    def __init__(self, base_url: str) -> None:
        self._url = base_url.rstrip("/") + "/api/v1/internal/voice/bookings"

    async def create_booking(self, *, contact_name: str, starts_at: str, ends_at: str,
                             timezone: str, idempotency_key: str) -> dict:
        return await asyncio.to_thread(
            self._post, contact_name, starts_at, ends_at, timezone, idempotency_key,
        )

    def _post(self, name: str, start: str, end: str, timezone: str, key: str) -> dict:
        try:
            UUID(key)
            zone = ZoneInfo(timezone)
            expected_start, expected_end = _instant(start), _instant(end)
            request = urllib.request.Request(
                self._url,
                data=json.dumps({"contact_name": name, "starts_at": start}).encode(),
                headers={"Content-Type": "application/json", "Accept": "application/json", "Idempotency-Key": key},
                method="POST",
            )
            with urllib.request.urlopen(request, timeout=5) as response:
                raw = response.read(MAX_RESPONSE_BYTES + 1)
                if response.status not in (200, 201) or len(raw) > MAX_RESPONSE_BYTES:
                    raise ValueError("Unexpected booking response")
            data = json.loads(raw)["data"]
            if (
                not isinstance(data, dict) or type(data.get("id")) is not int or data["id"] <= 0
                or data.get("status") not in ("confirmed", "pending", "unknown", "failed")
                or data.get("timezone") != CALENDAR_TIMEZONE
                or _instant(data["starts_at"]) != expected_start
                or _instant(data["ends_at"]) != expected_end
                or (data["status"] == "confirmed" and (not isinstance(data.get("event_id"), str) or not data["event_id"]))
            ):
                raise ValueError("Mismatched booking response")
            logger.info("Booking operation completed", extra={"booking_id": data["id"], "booking_status": data["status"]})
            return {
                "status": data["status"],
                "simulated": True,
                "booking": {
                    "id": data["id"], "status": data["status"],
                    "starts_at": expected_start.astimezone(zone).isoformat(),
                    "ends_at": expected_end.astimezone(zone).isoformat(),
                    "timezone": timezone, "calendar_timezone": CALENDAR_TIMEZONE,
                    "event_id": data.get("event_id"),
                },
            }
        except urllib.error.HTTPError as error:
            status = error.code
            error.close()
            if status == 409:
                return _outcome("conflict", "Laravel rejected the booking due to a conflict. Do not claim it was reserved. Check availability again and ask for a new selection and confirmation.")
            if status == 422:
                return _outcome("validation_error", "Laravel rejected the booking details. Clarify the name and selected time, check availability again, then ask for a new confirmation.")
        except (OSError, HTTPException, ValueError, KeyError, TypeError, OverflowError):
            pass
        # A timeout or malformed response may happen after the server commits.
        logger.warning("Booking outcome is uncertain; preserve the operation key")
        return _unknown()


@dataclass
class _Proposal:
    confirmation_id: str
    name: str
    starts_at: str
    ends_at: str
    timezone: str
    speech_turn: int
    task: asyncio.Task | None = None
    result: dict | None = None
    submitted: bool = False


class BookingWorkflow:
    def __init__(self, client: BookingClient) -> None:
        self._client = client
        self._availability: dict | None = None
        self._proposal: _Proposal | None = None
        self._speech_turn = 0

    def note_user_speech(self) -> None:
        self._speech_turn += 1

    def remember_availability(self, result: dict) -> None:
        self._availability = result if result.get("status") == "ok" else None
        if self._proposal is not None and not self._proposal.submitted:
            self._proposal = None

    def prepare_booking(self, contact_name: str, starts_at: str) -> dict:
        previous = self._proposal
        if previous and previous.submitted:
            if previous.result and previous.result["status"] == "confirmed":
                return previous.result
            if previous.task is not None or not previous.result or previous.result["status"] in ("unknown", "pending"):
                return _outcome("unresolved", "Resolve the previous booking with its original confirmation_id before changing any details. A replacement could create a duplicate.")
        try:
            name = contact_name.strip()
            if not name or len(name) > 255 or not self._availability:
                raise ValueError("Invalid selection")
            selected = _instant(starts_at)
            slot = next((slot for slot in self._availability["slots"] if _instant(slot["starts_at"]) == selected), None)
            if slot is None:
                raise ValueError("Slot was not offered")
        except (AttributeError, TypeError, ValueError):
            self._proposal = None
            return _outcome("invalid_selection", "Ask for a contact name and a time from a fresh availability result. Do not reserve an invented time.")

        if not previous or previous.submitted or (previous.name, previous.starts_at, previous.timezone) != (name, slot["starts_at"], self._availability["timezone"]):
            self._proposal = _Proposal(str(uuid4()), name, slot["starts_at"], slot["ends_at"], self._availability["timezone"], self._speech_turn)
        proposal = self._proposal
        # Repeating the read-back still needs a reply after that read-back.
        # Keep the operation UUID while resetting the confirmation boundary.
        proposal.speech_turn = self._speech_turn
        return {
            "status": "awaiting_confirmation", "confirmation_id": proposal.confirmation_id,
            "contact_name": proposal.name, "starts_at": proposal.starts_at,
            "ends_at": proposal.ends_at, "timezone": proposal.timezone,
            "message": "Read back this exact name, date, time and timezone. Ask for explicit confirmation and wait for a NEW spoken user reply before create_booking. This is a simulated calendar booking, not Google Calendar.",
        }

    async def create_booking(self, confirmation_id: str, confirmed: bool) -> dict:
        proposal = self._proposal
        if not proposal or proposal.confirmation_id != confirmation_id:
            return _outcome("confirmation_required", "Prepare the selected booking and ask for confirmation first; this confirmation_id is not current.")
        if confirmed is not True:
            if proposal.submitted:
                return proposal.result or _unknown()
            if confirmed is False:
                self._proposal = None
                return _outcome("cancelled", "No booking was submitted. Ask whether the caller wants another time.")
            return _outcome("confirmation_required", "Explicit caller confirmation is required.")
        if self._speech_turn <= proposal.speech_turn:
            return _outcome("confirmation_required", "Read back the details and wait for a new spoken user reply confirming them before submitting.")
        if proposal.result and proposal.result["status"] in ("confirmed", "conflict", "validation_error", "failed"):
            return proposal.result
        if proposal.task is None:
            proposal.submitted = True
            proposal.task = asyncio.create_task(self._submit(proposal), name="voice-booking-operation")
        try:
            # Interruption cancels the tool wait, not an already authorized POST.
            # The task retains its outcome; retries share this task and UUID.
            async with asyncio.timeout(8):
                return await asyncio.shield(proposal.task)
        except TimeoutError:
            return _unknown()

    async def _submit(self, proposal: _Proposal) -> dict:
        was_unresolved = proposal.result is not None and proposal.result["status"] in ("unknown", "pending")
        try:
            result = await self._client.create_booking(
                contact_name=proposal.name, starts_at=proposal.starts_at,
                ends_at=proposal.ends_at, timezone=proposal.timezone,
                idempotency_key=proposal.confirmation_id,
            )
            # A later request rejection cannot disprove an earlier commit whose
            # response was lost. Only a returned stored operation resolves it.
            proposal.result = _unknown() if was_unresolved and result["status"] in ("conflict", "validation_error") else result
        except Exception:
            logger.warning("Booking operation failed unexpectedly; outcome remains uncertain")
            proposal.result = _unknown()
        finally:
            proposal.task = None
        return proposal.result
