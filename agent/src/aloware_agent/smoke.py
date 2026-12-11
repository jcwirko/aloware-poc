"""Verify local registration, explicit dispatch, and a worker joining a room."""

import asyncio
import urllib.request
from uuid import uuid4

from livekit import api

from aloware_agent import AGENT_NAME


async def main() -> None:
    with urllib.request.urlopen("http://127.0.0.1:8081/", timeout=3) as response:
        if response.status != 200:
            raise RuntimeError("The agent has not registered with LiveKit")

    room_name = f"aloware-smoke-{uuid4().hex}"

    async with api.LiveKitAPI() as livekit:
        await livekit.room.create_room(api.CreateRoomRequest(name=room_name))
        try:
            await livekit.agent_dispatch.create_dispatch(
                api.CreateAgentDispatchRequest(
                    agent_name=AGENT_NAME,
                    room=room_name,
                    metadata='{"mode":"connectivity-check"}',
                )
            )

            async with asyncio.timeout(30):
                while True:
                    participants = await livekit.room.list_participants(
                        api.ListParticipantsRequest(room=room_name)
                    )
                    if any(
                        participant.kind == api.ParticipantInfo.AGENT
                        for participant in participants.participants
                    ):
                        break
                    await asyncio.sleep(0.5)
        finally:
            # Only the uniquely named room created by this check is deleted.
            await livekit.room.delete_room(api.DeleteRoomRequest(room=room_name))

    print("PASS: Python agent registered, dispatched, and joined a LiveKit room")


if __name__ == "__main__":
    asyncio.run(main())
