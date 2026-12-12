import asyncio
import contextlib
import logging
import os

from livekit.agents import AgentSession, JobContext
from livekit.plugins import google

from aloware_agent.session_config import SessionConfig
from aloware_agent.availability import AvailabilityClient
from aloware_agent.booking import BookingClient, BookingWorkflow
from aloware_agent.receptionist import Receptionist, bind_user_speech

logger = logging.getLogger(__name__)

async def start_conversation(ctx: JobContext, settings: SessionConfig) -> None:
    key = os.environ.get("GOOGLE_API_KEY", "").strip()
    if not key:
        logger.error("GOOGLE_API_KEY is not configured; no model connection was opened")
        ctx.shutdown(reason="Voice provider is not configured")
        return

    try:
        visitor = await asyncio.wait_for(ctx.wait_for_participant(), timeout=20)
    except TimeoutError:
        ctx.shutdown(reason="No visitor joined the room")
        return

    @ctx.room.on("participant_disconnected")
    def on_visitor_left(participant) -> None:
        if participant.identity == visitor.identity:
            ctx.shutdown(reason="Visitor left")

    if visitor.identity not in ctx.room.remote_participants:
        ctx.shutdown(reason="Visitor already left")
        return

    session = AgentSession(
        llm=google.realtime.RealtimeModel(
            model=os.environ.get("GEMINI_LIVE_MODEL", "gemini-3.8-live"),
            api_key=key,
            vertexai=False,
            voice="Puck",
        )
    )

    @session.on("close")
    def on_session_closed(_event) -> None:
        ctx.shutdown(reason="Voice session closed")

    @session.on("error")
    def on_session_error(event) -> None:
        if not getattr(event.error, "recoverable", False):
            logger.error("Voice provider failed; ending the demo session")
            ctx.shutdown(reason="Voice provider unavailable")

    async def end_at_deadline() -> None:
        await asyncio.sleep(settings.max_duration_seconds)
        # SDK shutdown closes the primary AgentSession and disconnects its room.
        # This limit remains effective even if the browser timer is disabled.
        ctx.shutdown(reason="Demo duration reached")

    deadline = asyncio.create_task(end_at_deadline(), name="voice-demo-deadline")

    async def cancel_deadline() -> None:
        deadline.cancel()
        with contextlib.suppress(asyncio.CancelledError):
            await deadline

    ctx.add_shutdown_callback(cancel_deadline)
    try:
        async with asyncio.timeout(30):
            base_url = os.environ.get("BACKEND_BASE_URL", "http://host.docker.internal:8000")
            availability = AvailabilityClient(base_url)
            bookings = BookingWorkflow(BookingClient(base_url))
            bind_user_speech(session, bookings)
            await session.start(room=ctx.room, agent=Receptionist(availability, bookings))
            await session.generate_reply(instructions="Greet the visitor briefly in Spanish, introduce yourself as an AI assistant, and ask how you can help.")
    except Exception:
        # Provider errors can contain request details; expose only a generic
        # outcome here. The browser handles the agent leaving the room.
        logger.error("The voice provider could not start; check credentials, model access, and quota")
        await session.aclose()
        ctx.shutdown(reason="Voice provider unavailable")
        raise RuntimeError("Voice provider unavailable") from None
