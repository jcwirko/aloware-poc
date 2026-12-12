import asyncio
import copy
import json
import unittest
from http.client import IncompleteRead
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from io import BytesIO
from threading import Thread
from unittest.mock import AsyncMock, MagicMock, patch
from urllib.error import HTTPError, URLError
from uuid import UUID

from aloware_agent.booking import BookingClient, BookingWorkflow


ZONE = "America/Argentina/Buenos_Aires"
START = "2027-01-04T14:00:00-03:00"
END = "2027-01-04T14:30:00-03:00"
NEXT_START = "2027-01-04T14:30:00-03:00"
NEXT_END = "2027-01-04T15:00:00-03:00"
KEY = "94579d5a-a414-4bcd-a0f5-10274d342f90"


def offered():
    return {
        "status": "ok", "date": "2027-01-04", "timezone": ZONE,
        "calendar_timezone": "America/Los_Angeles", "duration_minutes": 30,
        "slots": [
            {"starts_at": START, "ends_at": END},
            {"starts_at": NEXT_START, "ends_at": NEXT_END},
        ],
    }


def backend_booking(status="confirmed"):
    return {
        "id": 7, "status": status,
        "starts_at": "2027-01-04T09:00:00-08:00",
        "ends_at": "2027-01-04T09:30:00-08:00",
        "timezone": "America/Los_Angeles", "event_id": "simulated-7",
    }


def confirmed_result():
    return {
        "status": "confirmed", "simulated": True,
        "booking": {
            "id": 7, "status": "confirmed", "starts_at": START,
            "ends_at": END, "timezone": ZONE,
            "calendar_timezone": "America/Los_Angeles", "event_id": "simulated-7",
        },
    }


class BookingClientTest(unittest.IsolatedAsyncioTestCase):
    def response(self, payload, status=201):
        response = MagicMock()
        response.__enter__.return_value = response
        response.read.return_value = json.dumps(payload).encode()
        response.status = status
        return response

    async def create(self, client):
        return await client.create_booking(
            contact_name="Juan Blariza", starts_at=START, ends_at=END,
            timezone=ZONE, idempotency_key=KEY,
        )

    async def test_posts_only_name_and_selected_start_with_stable_header_and_timeout(self):
        client = BookingClient("http://backend:8000/")
        with patch("urllib.request.urlopen", return_value=self.response({"data": backend_booking()})) as opener:
            result = await self.create(client)
        request = opener.call_args.args[0]
        self.assertEqual(request.full_url, "http://backend:8000/api/v1/internal/voice/bookings")
        self.assertEqual(request.get_method(), "POST")
        self.assertEqual(json.loads(request.data), {"contact_name": "Juan Blariza", "starts_at": START})
        self.assertEqual(dict((name.lower(), value) for name, value in request.header_items())["idempotency-key"], KEY)
        self.assertEqual(request.get_header("Content-type"), "application/json")
        self.assertEqual(request.get_header("Accept"), "application/json")
        self.assertEqual(opener.call_args.kwargs["timeout"], 5)
        self.assertEqual(result, confirmed_result())

    async def test_idempotent_200_replay_is_a_confirmed_result(self):
        client = BookingClient("http://backend:8000")
        with patch("urllib.request.urlopen", return_value=self.response({"data": backend_booking()}, status=200)):
            result = await self.create(client)
        self.assertEqual(result["status"], "confirmed")
        self.assertEqual(result["booking"]["id"], 7)

    async def test_nonconfirmed_backend_states_are_never_announced_as_confirmed(self):
        client = BookingClient("http://backend:8000")
        for status in ["pending", "unknown", "failed"]:
            with self.subTest(status=status), patch("urllib.request.urlopen", return_value=self.response({"data": backend_booking(status)})):
                result = await self.create(client)
            self.assertEqual(result["status"], status)

    async def test_definitive_http_rejections_are_distinct_and_sanitized(self):
        client = BookingClient("http://backend:8000")
        for http_status, result_status in [(409, "conflict"), (422, "validation_error")]:
            error = HTTPError("http://private-backend", http_status, "private diagnostics", {}, BytesIO(b"private response body"))
            with self.subTest(status=http_status), patch("urllib.request.urlopen", side_effect=error):
                result = await self.create(client)
            self.assertEqual(result["status"], result_status)
            self.assertNotIn("private", json.dumps(result))

    async def test_transport_and_server_failures_preserve_uncertain_write_outcome(self):
        client = BookingClient("http://backend:8000")
        errors = [TimeoutError("private diagnostics"), URLError("private diagnostics")]
        errors.extend(HTTPError("http://private-backend", code, "private diagnostics", {}, BytesIO(b"private response body")) for code in [404, 429, 500, 503])
        for error in errors:
            with self.subTest(error=repr(error)), patch("urllib.request.urlopen", side_effect=error):
                result = await self.create(client)
            self.assertEqual(result["status"], "unknown")
            self.assertNotIn("private", json.dumps(result))

    async def test_truncated_or_invalid_response_is_unknown_since_write_may_have_completed(self):
        client = BookingClient("http://backend:8000")
        for value in [b"<html>private diagnostics</html>", IncompleteRead(b"private diagnostics", 100)]:
            response = self.response({})
            if isinstance(value, Exception):
                response.read.side_effect = value
            else:
                response.read.return_value = value
            with self.subTest(value=repr(value)), patch("urllib.request.urlopen", return_value=response):
                result = await self.create(client)
            self.assertEqual(result["status"], "unknown")
            self.assertNotIn("private", json.dumps(result))

    async def test_malformed_or_mismatched_booking_cannot_confirm_a_different_operation(self):
        client = BookingClient("http://backend:8000")
        payloads = [None, {}, {"data": None}]
        for field, value in [
            ("id", 0), ("id", True), ("status", "invented"),
            ("starts_at", "2027-01-04T10:00:00-08:00"),
            ("ends_at", "2027-01-04T10:30:00-08:00"),
            ("starts_at", "2027-01-04T09:00:00"),
            ("timezone", "UTC"), ("event_id", None), ("event_id", ""),
        ]:
            data = copy.deepcopy(backend_booking())
            data[field] = value
            payloads.append({"data": data})
        for payload in payloads:
            with self.subTest(payload=payload), patch("urllib.request.urlopen", return_value=self.response(payload)):
                result = await self.create(client)
            self.assertEqual(result["status"], "unknown")


class BookingWorkflowTest(unittest.IsolatedAsyncioTestCase):
    def setUp(self):
        self.client = AsyncMock()
        self.client.create_booking.return_value = confirmed_result()
        self.workflow = BookingWorkflow(self.client)
        self.workflow.remember_availability(offered())

    def prepare(self, name="Juan Blariza", start=START):
        return self.workflow.prepare_booking(name, start)

    async def test_prepares_confirmation_in_callers_timezone_without_posting(self):
        result = self.prepare()
        self.assertEqual(result["status"], "awaiting_confirmation")
        UUID(result["confirmation_id"])
        self.assertEqual(result["contact_name"], "Juan Blariza")
        self.assertEqual(result["starts_at"], START)
        self.assertEqual(result["ends_at"], END)
        self.assertEqual(result["timezone"], ZONE)
        self.client.create_booking.assert_not_awaited()

    async def test_unoffered_slot_and_missing_availability_cannot_prepare_a_write(self):
        for workflow, start in [
            (self.workflow, "2027-01-04T19:00:00-03:00"),
            (BookingWorkflow(self.client), START),
        ]:
            with self.subTest(start=start):
                result = workflow.prepare_booking("Juan Blariza", start)
            self.assertEqual(result["status"], "invalid_selection")
        self.client.create_booking.assert_not_awaited()

    async def test_same_selection_preserves_uuid_and_correction_invalidates_old_confirmation(self):
        original = self.prepare()
        repeated = self.prepare()
        self.assertEqual(original["confirmation_id"], repeated["confirmation_id"])
        changed = self.prepare(start=NEXT_START)
        self.assertNotEqual(original["confirmation_id"], changed["confirmation_id"])
        self.workflow.note_user_speech()
        result = await self.workflow.create_booking(original["confirmation_id"], True)
        self.assertNotEqual(result["status"], "confirmed")
        self.client.create_booking.assert_not_awaited()

    async def test_declined_confirmation_creates_no_booking(self):
        proposal = self.prepare()
        self.workflow.note_user_speech()
        result = await self.workflow.create_booking(proposal["confirmation_id"], False)
        self.assertEqual(result["status"], "cancelled")
        self.client.create_booking.assert_not_awaited()

    async def test_model_cannot_prepare_and_confirm_without_a_new_user_speech_turn(self):
        proposal = self.prepare()
        result = await self.workflow.create_booking(proposal["confirmation_id"], True)
        self.assertEqual(result["status"], "confirmation_required")
        self.client.create_booking.assert_not_awaited()

    async def test_repeating_summary_requires_another_reply_even_when_uuid_is_preserved(self):
        original = self.prepare()
        self.workflow.note_user_speech()
        repeated = self.prepare()
        self.assertEqual(repeated["confirmation_id"], original["confirmation_id"])
        result = await self.workflow.create_booking(repeated["confirmation_id"], True)
        self.assertEqual(result["status"], "confirmation_required")
        self.client.create_booking.assert_not_awaited()
        self.workflow.note_user_speech()
        result = await self.workflow.create_booking(repeated["confirmation_id"], True)
        self.assertEqual(result["status"], "confirmed")
        self.client.create_booking.assert_awaited_once()

    async def test_truthy_nonboolean_confirmation_never_authorizes_a_post(self):
        for confirmed in [1, "true", None]:
            with self.subTest(confirmed=confirmed):
                proposal = self.prepare()
                self.workflow.note_user_speech()
                result = await self.workflow.create_booking(proposal["confirmation_id"], confirmed)
                self.assertNotEqual(result["status"], "confirmed")
        self.client.create_booking.assert_not_awaited()

    async def test_confirmed_turn_posts_exact_selection_and_caches_success(self):
        proposal = self.prepare()
        self.workflow.note_user_speech()
        result = await self.workflow.create_booking(proposal["confirmation_id"], True)
        repeated = await self.workflow.create_booking(proposal["confirmation_id"], True)
        self.assertEqual(result, confirmed_result())
        self.assertEqual(repeated, result)
        self.client.create_booking.assert_awaited_once_with(
            contact_name="Juan Blariza", starts_at=START, ends_at=END,
            timezone=ZONE, idempotency_key=proposal["confirmation_id"],
        )

    async def test_unknown_result_retries_same_key_and_blocks_changing_the_operation(self):
        self.client.create_booking.side_effect = [{"status": "unknown"}, confirmed_result()]
        proposal = self.prepare()
        self.workflow.note_user_speech()
        first = await self.workflow.create_booking(proposal["confirmation_id"], True)
        self.assertEqual(first["status"], "unknown")
        changed = self.prepare(start=NEXT_START)
        self.assertEqual(changed["status"], "unresolved")
        second = await self.workflow.create_booking(proposal["confirmation_id"], True)
        self.assertEqual(second["status"], "confirmed")
        calls = self.client.create_booking.await_args_list
        self.assertEqual(len(calls), 2)
        self.assertEqual(calls[0].kwargs["idempotency_key"], calls[1].kwargs["idempotency_key"])
        self.assertEqual(calls[0].kwargs["starts_at"], calls[1].kwargs["starts_at"])

    async def test_pending_result_cannot_be_replaced_with_another_booking(self):
        self.client.create_booking.return_value = {"status": "pending"}
        proposal = self.prepare()
        self.workflow.note_user_speech()
        await self.workflow.create_booking(proposal["confirmation_id"], True)
        self.assertEqual(self.prepare(start=NEXT_START)["status"], "unresolved")
        self.client.create_booking.assert_awaited_once()

    async def test_retry_rejection_cannot_disprove_an_earlier_uncertain_write(self):
        for later_status in ["validation_error", "conflict"]:
            with self.subTest(later_status=later_status):
                client = AsyncMock()
                client.create_booking.side_effect = [{"status": "unknown"}, {"status": later_status}]
                workflow = BookingWorkflow(client)
                workflow.remember_availability(offered())
                proposal = workflow.prepare_booking("Juan Blariza", START)
                workflow.note_user_speech()
                first = await workflow.create_booking(proposal["confirmation_id"], True)
                self.assertEqual(first["status"], "unknown")
                second = await workflow.create_booking(proposal["confirmation_id"], True)
                self.assertEqual(second["status"], "unknown")
                replacement = workflow.prepare_booking("Juan Blariza", NEXT_START)
                self.assertEqual(replacement["status"], "unresolved")
                self.assertEqual(client.create_booking.await_count, 2)
                self.assertEqual(
                    client.create_booking.await_args_list[0].kwargs["idempotency_key"],
                    client.create_booking.await_args_list[1].kwargs["idempotency_key"],
                )

    async def test_one_confirmed_booking_per_conversation_prevents_accidental_second_operation(self):
        proposal = self.prepare()
        self.workflow.note_user_speech()
        await self.workflow.create_booking(proposal["confirmation_id"], True)
        result = self.prepare(start=NEXT_START)
        self.assertEqual(result["status"], "confirmed")
        self.client.create_booking.assert_awaited_once()

    async def test_interruption_does_not_cancel_inflight_write_or_start_a_second_post(self):
        started = asyncio.Event()
        finish = asyncio.Event()

        async def delayed(**kwargs):
            started.set()
            await finish.wait()
            return confirmed_result()

        self.client.create_booking.side_effect = delayed
        proposal = self.prepare()
        self.workflow.note_user_speech()
        request = asyncio.create_task(self.workflow.create_booking(proposal["confirmation_id"], True))
        await asyncio.wait_for(started.wait(), timeout=1)
        request.cancel()
        with self.assertRaises(asyncio.CancelledError):
            await request
        finish.set()
        result = await self.workflow.create_booking(proposal["confirmation_id"], True)
        self.assertEqual(result["status"], "confirmed")
        self.client.create_booking.assert_awaited_once()

    async def test_conflict_allows_another_selection_only_after_new_confirmation(self):
        self.client.create_booking.return_value = {"status": "conflict"}
        proposal = self.prepare()
        self.workflow.note_user_speech()
        result = await self.workflow.create_booking(proposal["confirmation_id"], True)
        self.assertEqual(result["status"], "conflict")
        changed = self.prepare(start=NEXT_START)
        self.assertEqual(changed["status"], "awaiting_confirmation")
        self.assertNotEqual(changed["confirmation_id"], proposal["confirmation_id"])
        self.assertEqual((await self.workflow.create_booking(changed["confirmation_id"], True))["status"], "confirmation_required")
        self.client.create_booking.assert_awaited_once()


class BookingTransportIntegrationTest(unittest.IsolatedAsyncioTestCase):
    async def test_retry_after_committed_but_unreadable_response_replays_one_booking(self):
        rows = {}
        requests = []

        class Handler(BaseHTTPRequestHandler):
            def log_message(self, format, *args):
                pass

            def do_POST(self):
                payload = json.loads(self.rfile.read(int(self.headers["Content-Length"])))
                key = self.headers["Idempotency-Key"]
                requests.append({"path": self.path, "key": key, "payload": payload})
                is_new = key not in rows
                if is_new:
                    # Commit before losing the usable response. A retry must
                    # replay this row, not issue a replacement operation.
                    rows[key] = backend_booking()
                body = b'{"data":' if is_new else json.dumps({"data": rows[key]}).encode()
                self.send_response(201 if is_new else 200)
                self.send_header("Content-Type", "application/json")
                self.send_header("Content-Length", str(len(body)))
                self.end_headers()
                self.wfile.write(body)

        server = ThreadingHTTPServer(("127.0.0.1", 0), Handler)
        thread = Thread(target=server.serve_forever, daemon=True)
        thread.start()
        try:
            client = BookingClient(f"http://127.0.0.1:{server.server_port}")
            workflow = BookingWorkflow(client)
            workflow.remember_availability(offered())
            proposal = workflow.prepare_booking("Juan Blariza", START)
            workflow.note_user_speech()

            first = await workflow.create_booking(proposal["confirmation_id"], True)
            self.assertEqual(first["status"], "unknown")
            self.assertEqual(len(rows), 1)

            second = await workflow.create_booking(proposal["confirmation_id"], True)
            self.assertEqual(second, confirmed_result())
            third = await workflow.create_booking(proposal["confirmation_id"], True)
            self.assertEqual(third, second)

            self.assertEqual(len(rows), 1)
            self.assertEqual(len(requests), 2)
            self.assertEqual([request["key"] for request in requests], [proposal["confirmation_id"]] * 2)
            self.assertEqual([request["path"] for request in requests], ["/api/v1/internal/voice/bookings"] * 2)
            self.assertEqual([request["payload"] for request in requests], [{"contact_name": "Juan Blariza", "starts_at": START}] * 2)
        finally:
            await asyncio.to_thread(server.shutdown)
            server.server_close()
            thread.join(timeout=1)


if __name__ == "__main__":
    unittest.main()
