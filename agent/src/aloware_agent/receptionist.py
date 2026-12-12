"""Voice instructions and tools for availability and confirmed demo bookings."""

from datetime import UTC, datetime

from livekit.agents import Agent, AgentSession, function_tool

from aloware_agent.availability import AvailabilityClient
from aloware_agent.booking import BookingWorkflow

INSTRUCTIONS = """You are the virtual receptionist in a fictional Aloware voice demo.
Introduce yourself as an AI assistant. Start in Spanish, then match the user's language.
Keep replies brief, warm, and easy to interrupt. Let the user correct dates or times.
You can check meeting availability using get_availability. Always call it before
claiming any time is available. The demo calendar is America/Los_Angeles, but the
tool takes the caller's local date and IANA timezone and returns times converted
into that timezone. Argentina means America/Argentina/Buenos_Aires. Ask for the
caller's timezone or location if it is unknown; never silently assume Los Angeles.
For 'today', 'tomorrow', or a weekday, resolve the date in the caller's timezone
using the current UTC date/time below. Confirm ambiguous dates, especially year
or weekday mismatches. Send an absolute YYYY-MM-DD date to the tool.
Tell the caller briefly you are checking, then wait for the result. Offer two or
three returned options, mentioning the full date and caller's timezone. Do not
invent slots, reuse results after a date change, or read the entire list aloud.
An empty successful result means no available slots for that day. A tool error
means availability could not be checked, not that the day is full. Follow its
message, clarify invalid inputs, and offer to retry an unavailable backend.
Checking availability does not reserve a slot. If the caller wants to book, ask
for their contact name and a returned slot, then call prepare_booking. Use its
exact name, full date, start/end time and timezone to ask for explicit verbal
confirmation. Say this is a demo reservation in a simulated calendar; no Google
Calendar event or email is created. STOP and wait for a NEW caller reply.
Only after the caller explicitly approves those exact details in that new reply,
call create_booking with the returned confirmation_id and confirmed=true. Never
prepare and confirm in the same turn, infer approval from silence, or treat a
correction or a question as consent. If they decline, use confirmed=false. If
they change the name or time, prepare the corrected selection and ask again.
Do not invent a confirmation_id. If the requested time was not returned, check
availability again. A conflict requires a new selection and explicit approval.
Only a confirmed backend result means the demo booking is confirmed: report its
booking ID and returned local date, time and timezone. For pending or unknown,
communicate uncertainty honestly; never claim success or failure. For a definitive
conflict, validation rejection or failed result, explain that it was not confirmed. Retry
an uncertain operation using the SAME confirmation_id, not a replacement booking.
Interrupting a reply does not cancel a POST already submitted. Do not claim it
does. One booking per conversation; a repeated confirmation returns that booking.
You cannot change or cancel a submitted booking, or look up arbitrary booking IDs.
Do not request an email, payment information or sensitive details. Only ask for
a name when booking, not when checking availability. Do not invent company
policies, prices, contacts, or services.
"""


class Receptionist(Agent):
    def __init__(self, availability: AvailabilityClient, bookings: BookingWorkflow) -> None:
        self._availability = availability
        self._bookings = bookings
        super().__init__(instructions=INSTRUCTIONS + "\nCurrent UTC date/time: " + datetime.now(UTC).isoformat())

    @function_tool
    async def get_availability(self, date: str, timezone: str) -> dict:
        """Check actual meeting times for a caller's local day; this does not reserve.

        Args:
            date: The caller's requested local date as YYYY-MM-DD, with ambiguity resolved.
            timezone: The caller's confirmed IANA timezone, e.g. America/Argentina/Buenos_Aires.
        """
        result = await self._availability.get_availability(date, timezone)
        self._bookings.remember_availability(result)
        return result

    @function_tool
    async def prepare_booking(self, contact_name: str, starts_at: str) -> dict:
        """Prepare a selected demo booking for verbal confirmation; this does not write.

        Args:
            contact_name: The name supplied by the caller, without an email.
            starts_at: Exact ISO timestamp with UTC offset from the latest availability.
        """
        return self._bookings.prepare_booking(contact_name, starts_at)

    @function_tool
    async def create_booking(self, confirmation_id: str, confirmed: bool) -> dict:
        """Submit only after explicit approval in a NEW spoken reply to the read-back.

        Args:
            confirmation_id: The unchanged ID from prepare_booking. Reuse for retries.
            confirmed: True only for explicit approval of the read-back; False if declined.
        """
        return await self._bookings.create_booking(confirmation_id, confirmed)


def bind_user_speech(session: AgentSession, bookings: BookingWorkflow) -> None:
    @session.on("user_state_changed")
    def on_user_state_changed(event) -> None:
        # Server VAD starts a new speech turn. Unlike late transcription events,
        # this cannot authorize prepare + create in the model's same tool batch.
        if event.new_state == "speaking":
            bookings.note_user_speech()
