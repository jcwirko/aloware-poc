import copy
import json
import unittest
from datetime import datetime, timedelta, timezone
from io import BytesIO
from http.client import IncompleteRead
from unittest.mock import AsyncMock, MagicMock, patch
from urllib.error import HTTPError, URLError

from aloware_agent.availability import AvailabilityBackendError, AvailabilityClient


CALENDAR_TIMEZONE = "America/Los_Angeles"


def fixed_now():
    return datetime(2026, 12, 11, 18, 0, tzinfo=timezone.utc)


def slot(starts_at):
    start = datetime.fromisoformat(starts_at)
    return {
        "starts_at": start.isoformat(),
        "ends_at": (start + timedelta(minutes=30)).isoformat(),
    }


def availability(date, slots=None):
    return {
        "date": date,
        "timezone": CALENDAR_TIMEZONE,
        "duration_minutes": 30,
        "slots": slots or [],
    }


class AvailabilityClientTest(unittest.IsolatedAsyncioTestCase):
    async def test_past_caller_day_is_rejected_even_if_calendar_day_is_still_today(self):
        client = AvailabilityClient("http://backend:8000", now=lambda: datetime.fromisoformat("2026-12-12T02:00:00+00:00"))
        with patch.object(client, "_request_date", new=AsyncMock(return_value=availability("2026-12-11"))) as request:
            result = await client.get_availability("2026-12-11", "Asia/Tokyo")
        self.assertEqual(result["code"], "invalid_date")
        request.assert_not_awaited()

    async def test_argentina_day_fetches_calendar_days_and_returns_only_local_day_slots(self):
        client = AvailabilityClient("http://backend:8000", now=fixed_now)
        previous_day = availability("2027-01-03", [
            slot("2027-01-03T18:30:00-08:00"),
            slot("2027-01-03T19:00:00-08:00"),
        ])
        current_day = availability("2027-01-04", [
            slot("2027-01-04T19:00:00-08:00"),
            slot("2027-01-04T18:30:00-08:00"),
            slot("2027-01-04T09:00:00-08:00"),
            slot("2027-01-04T09:00:00-08:00"),
        ])
        with patch.object(client, "_request_date", new=AsyncMock(side_effect=[previous_day, current_day])) as request:
            result = await client.get_availability("2027-01-04", "America/Argentina/Buenos_Aires")

        self.assertEqual([call.args[0] for call in request.await_args_list], ["2027-01-03", "2027-01-04"])
        self.assertEqual(result, {
            "status": "ok",
            "date": "2027-01-04",
            "timezone": "America/Argentina/Buenos_Aires",
            "calendar_timezone": CALENDAR_TIMEZONE,
            "duration_minutes": 30,
            "slots": [
                slot("2027-01-04T00:00:00-03:00"),
                slot("2027-01-04T14:00:00-03:00"),
                slot("2027-01-04T23:30:00-03:00"),
            ],
        })

    async def test_calendar_timezone_needs_one_request(self):
        client = AvailabilityClient("http://backend:8000", now=fixed_now)
        data = availability("2027-01-04", [slot("2027-01-04T10:00:00-08:00")])
        with patch.object(client, "_request_date", new=AsyncMock(return_value=data)) as request:
            result = await client.get_availability("2027-01-04", CALENDAR_TIMEZONE)
        request.assert_awaited_once_with("2027-01-04")
        self.assertEqual(result["slots"], data["slots"])

    async def test_empty_availability_is_a_success_not_a_backend_failure(self):
        client = AvailabilityClient("http://backend:8000", now=fixed_now)
        with patch.object(client, "_request_date", new=AsyncMock(return_value=availability("2027-01-04"))):
            result = await client.get_availability("2027-01-04", CALENDAR_TIMEZONE)
        self.assertEqual(result["status"], "ok")
        self.assertEqual(result["slots"], [])

    async def test_today_skips_past_calendar_day_instead_of_requesting_rejected_history(self):
        client = AvailabilityClient("http://backend:8000", now=fixed_now)
        data = availability("2026-12-11", [slot("2026-12-11T10:30:00-08:00")])
        with patch.object(client, "_request_date", new=AsyncMock(return_value=data)) as request:
            result = await client.get_availability("2026-12-11", "America/Argentina/Buenos_Aires")
        request.assert_awaited_once_with("2026-12-11")
        self.assertEqual(result["status"], "ok")
        self.assertEqual(result["slots"], [slot("2026-12-11T15:30:00-03:00")])

    async def test_past_requested_day_is_rejected_without_http(self):
        client = AvailabilityClient("http://backend:8000", now=fixed_now)
        with patch.object(client, "_request_date", new=AsyncMock()) as request:
            result = await client.get_availability("2026-12-10", "America/Argentina/Buenos_Aires")
        self.assertEqual(result["status"], "error")
        self.assertEqual(result["code"], "invalid_date")
        self.assertEqual(result["slots"], [])
        request.assert_not_awaited()

    async def test_invalid_date_is_rejected_before_http(self):
        client = AvailabilityClient("http://backend:8000", now=fixed_now)
        for date in ["tomorrow", "2027-1-4", "2027-02-30", "2027-01-04T10:00:00", "", None]:
            with self.subTest(date=date), patch.object(client, "_request_date", new=AsyncMock()) as request:
                result = await client.get_availability(date, CALENDAR_TIMEZONE)
                self.assertEqual(result["status"], "error")
                self.assertEqual(result["code"], "invalid_date")
                self.assertEqual(result["slots"], [])
                request.assert_not_awaited()

    async def test_invalid_timezone_is_rejected_before_http(self):
        client = AvailabilityClient("http://backend:8000", now=fixed_now)
        for timezone in ["Argentina", "-03:00", "", "../../etc/passwd", None]:
            with self.subTest(timezone=timezone), patch.object(client, "_request_date", new=AsyncMock()) as request:
                result = await client.get_availability("2027-01-04", timezone)
                self.assertEqual(result["status"], "error")
                self.assertEqual(result["code"], "invalid_timezone")
                self.assertEqual(result["slots"], [])
                request.assert_not_awaited()

    async def test_dst_day_uses_local_midnights_and_excludes_next_local_day(self):
        client = AvailabilityClient("http://backend:8000", now=fixed_now)
        data = [
            availability("2027-03-13", [
                slot("2027-03-13T20:30:00-08:00"),
                slot("2027-03-13T21:00:00-08:00"),
            ]),
            availability("2027-03-14", [
                slot("2027-03-14T20:30:00-07:00"),
                slot("2027-03-14T21:00:00-07:00"),
            ]),
        ]
        with patch.object(client, "_request_date", new=AsyncMock(side_effect=data)) as request:
            result = await client.get_availability("2027-03-14", "America/New_York")
        self.assertEqual([call.args[0] for call in request.await_args_list], ["2027-03-13", "2027-03-14"])
        self.assertEqual(result["slots"], [
            slot("2027-03-14T00:00:00-05:00"),
            slot("2027-03-14T23:30:00-04:00"),
        ])

    async def test_failed_second_day_does_not_expose_partial_availability_or_error_details(self):
        client = AvailabilityClient("http://backend:8000", now=fixed_now)
        with patch.object(client, "_request_date", new=AsyncMock(side_effect=[
            availability("2027-01-03", [slot("2027-01-03T19:00:00-08:00")]),
            AvailabilityBackendError("secret upstream diagnostics"),
        ])):
            result = await client.get_availability("2027-01-04", "America/Argentina/Buenos_Aires")
        self.assertEqual(result["status"], "error")
        self.assertEqual(result["code"], "backend_unavailable")
        self.assertEqual(result["slots"], [])
        self.assertNotIn("secret upstream diagnostics", json.dumps(result))


class AvailabilityHttpTest(unittest.IsolatedAsyncioTestCase):
    async def test_truncated_http_response_is_a_sanitized_backend_failure(self):
        client = AvailabilityClient("http://backend:8000")
        response = self.response({})
        response.read.side_effect = IncompleteRead(b"private backend diagnostics", 100)
        with patch("urllib.request.urlopen", return_value=response), self.assertRaises(AvailabilityBackendError) as caught:
            await client._request_date("2027-01-04")
        self.assertNotIn("private backend diagnostics", str(caught.exception))

    def response(self, payload):
        response = MagicMock()
        response.__enter__.return_value = response
        response.read.return_value = json.dumps(payload).encode()
        response.status = 200
        return response

    async def test_posts_only_calendar_date_to_fixed_availability_endpoint_with_timeout(self):
        client = AvailabilityClient("http://backend:8000/", now=fixed_now)
        data = availability("2027-01-04", [slot("2027-01-04T10:00:00-08:00")])
        with patch("urllib.request.urlopen", return_value=self.response({"data": data})) as opener:
            result = await client._request_date("2027-01-04")
        self.assertEqual(result, data)
        request = opener.call_args.args[0]
        self.assertEqual(request.full_url, "http://backend:8000/api/v1/internal/voice/availability")
        self.assertEqual(request.get_method(), "POST")
        self.assertEqual(json.loads(request.data), {"date": "2027-01-04"})
        self.assertEqual(request.get_header("Content-type"), "application/json")
        self.assertEqual(request.get_header("Accept"), "application/json")
        self.assertEqual(opener.call_args.kwargs["timeout"], 5)

    async def test_http_and_transport_errors_become_generic_backend_errors(self):
        client = AvailabilityClient("http://backend:8000", now=fixed_now)
        errors = [TimeoutError("secret upstream diagnostics"), URLError("secret upstream diagnostics")]
        errors.extend(HTTPError("http://backend", status, "secret upstream diagnostics", {}, BytesIO(b"private response")) for status in [422, 429, 500])
        for error in errors:
            with self.subTest(error=type(error).__name__), patch("urllib.request.urlopen", side_effect=error):
                with self.assertRaises(AvailabilityBackendError) as caught:
                    await client._request_date("2027-01-04")
                self.assertNotIn("secret upstream diagnostics", str(caught.exception))
                self.assertNotIn("private response", str(caught.exception))

    async def test_invalid_json_becomes_generic_backend_error(self):
        client = AvailabilityClient("http://backend:8000", now=fixed_now)
        response = self.response({})
        response.read.return_value = b"<html>private response</html>"
        with patch("urllib.request.urlopen", return_value=response), self.assertRaises(AvailabilityBackendError):
            await client._request_date("2027-01-04")

    async def test_malformed_or_inconsistent_backend_data_is_rejected(self):
        client = AvailabilityClient("http://backend:8000", now=fixed_now)
        valid = availability("2027-01-04", [slot("2027-01-04T10:00:00-08:00")])
        malformed = [None, [], {}, {"data": None}]
        for key, value in [("date", "2027-01-05"), ("timezone", "UTC"), ("duration_minutes", 0), ("duration_minutes", True), ("slots", None), ("slots", [{}])]:
            data = copy.deepcopy(valid)
            data[key] = value
            malformed.append({"data": data})
        for starts_at, ends_at in [
            ("2027-01-04T10:00:00", "2027-01-04T10:30:00"),
            ("2027-01-04T10:00:00-08:00", "2027-01-04T10:00:00-08:00"),
            ("2027-01-04T10:00:00-08:00", "2027-01-04T10:15:00-08:00"),
            ("2027-01-05T10:00:00-08:00", "2027-01-05T10:30:00-08:00"),
        ]:
            data = copy.deepcopy(valid)
            data["slots"] = [{"starts_at": starts_at, "ends_at": ends_at}]
            malformed.append({"data": data})
        for payload in malformed:
            with self.subTest(payload=payload), patch("urllib.request.urlopen", return_value=self.response(payload)):
                with self.assertRaises(AvailabilityBackendError):
                    await client._request_date("2027-01-04")


if __name__ == "__main__":
    unittest.main()
