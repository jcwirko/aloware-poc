import json
import unittest

from aloware_agent.session_config import parse_session_config


class SessionConfigTest(unittest.TestCase):
    def test_connectivity_check_never_requests_a_model_session(self):
        settings = parse_session_config('{"mode":"connectivity-check"}')
        self.assertTrue(settings.connectivity_check)
        self.assertEqual(settings.max_duration_seconds, 0)

    def test_voice_duration_comes_from_server_dispatch_metadata(self):
        settings = parse_session_config('{"mode":"voice","max_duration_seconds":180}')
        self.assertFalse(settings.connectivity_check)
        self.assertEqual(settings.max_duration_seconds, 180)

    def test_invalid_dispatch_cannot_start_a_voice_provider(self):
        for metadata in ["", "invalid", "[]", "null", "{}", '{"mode":"other"}']:
            with self.subTest(metadata=metadata), self.assertRaises(ValueError):
                parse_session_config(metadata)

    def test_voice_duration_is_required_and_bounded(self):
        for duration in [None, True, 0, -1, 601, "180", 1.5]:
            metadata = json.dumps({"mode": "voice", "max_duration_seconds": duration})
            with self.subTest(duration=duration), self.assertRaises(ValueError):
                parse_session_config(metadata)

    def test_duration_boundaries_are_accepted(self):
        for duration in [1, 600]:
            settings = parse_session_config(json.dumps({"mode": "voice", "max_duration_seconds": duration}))
            self.assertEqual(settings.max_duration_seconds, duration)


if __name__ == "__main__":
    unittest.main()
