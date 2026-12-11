import logging

from livekit.agents import AgentServer, AutoSubscribe, JobContext

from aloware_agent import AGENT_NAME
from aloware_agent.session_config import parse_session_config

logger = logging.getLogger(__name__)

server = AgentServer(
    host="127.0.0.1",
    port=8081,
    num_idle_processes=0,
    drain_timeout=10,
)


@server.rtc_session(agent_name=AGENT_NAME)
async def entrypoint(ctx: JobContext) -> None:
    """Handle explicit voice sessions and model-free connectivity checks."""

    @ctx.room.on("disconnected")
    def on_disconnected(*_args: object) -> None:
        ctx.shutdown(reason="Room disconnected")

    try:
        settings = parse_session_config(ctx.job.metadata)
    except ValueError:
        logger.warning("Rejected invalid agent dispatch metadata")
        ctx.shutdown(reason="Invalid dispatch")
        return

    subscription = AutoSubscribe.SUBSCRIBE_NONE if settings.connectivity_check else AutoSubscribe.AUDIO_ONLY
    await ctx.connect(auto_subscribe=subscription)
    logger.info("Agent connected to room", extra={"room": ctx.room.name})

    if not settings.connectivity_check:
        from aloware_agent.conversation import start_conversation

        await start_conversation(ctx, settings)
