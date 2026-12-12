import importlib.util
import unittest
from types import SimpleNamespace
from unittest.mock import AsyncMock, MagicMock

if importlib.util.find_spec("livekit") is not None:
    from aloware_agent.receptionist import Receptionist, bind_user_speech


@unittest.skipUnless(importlib.util.find_spec("livekit") is not None, "LiveKit SDK is installed in the agent container")
class ReceptionistTest(unittest.IsolatedAsyncioTestCase):
    async def test_remembers_only_real_availability_and_registers_booking_tools(self):
        client = AsyncMock()
        workflow = MagicMock()
        client.get_availability.return_value = {"status": "ok", "slots": []}
        agent = Receptionist(client, workflow)
        result = await agent.get_availability("2027-01-04", "America/Argentina/Buenos_Aires")
        client.get_availability.assert_awaited_once_with("2027-01-04", "America/Argentina/Buenos_Aires")
        workflow.remember_availability.assert_called_once_with(result)
        self.assertEqual(result, client.get_availability.return_value)
        self.assertEqual({tool.info.name for tool in agent.tools}, {"get_availability", "prepare_booking", "create_booking"})

    async def test_booking_tools_delegate_to_confirmation_workflow(self):
        workflow = MagicMock()
        workflow.prepare_booking.return_value = {"status": "awaiting_confirmation"}
        workflow.create_booking = AsyncMock(return_value={"status": "confirmed"})
        agent = Receptionist(AsyncMock(), workflow)
        self.assertEqual(await agent.prepare_booking("Juan", "2027-01-04T14:00:00-03:00"), {"status": "awaiting_confirmation"})
        workflow.prepare_booking.assert_called_once_with("Juan", "2027-01-04T14:00:00-03:00")
        self.assertEqual(await agent.create_booking("proposal-id", True), {"status": "confirmed"})
        workflow.create_booking.assert_awaited_once_with("proposal-id", True)

    async def test_only_a_new_speaking_event_advances_confirmation_gate(self):
        workflow = MagicMock()
        callbacks = {}
        session = MagicMock()
        session.on.side_effect = lambda event: lambda callback: callbacks.setdefault(event, callback)
        bind_user_speech(session, workflow)
        callbacks["user_state_changed"](SimpleNamespace(new_state="listening"))
        workflow.note_user_speech.assert_not_called()
        callbacks["user_state_changed"](SimpleNamespace(new_state="speaking"))
        workflow.note_user_speech.assert_called_once_with()
