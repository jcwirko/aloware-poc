import json
from dataclasses import dataclass


@dataclass(frozen=True)
class SessionConfig:
    connectivity_check: bool
    max_duration_seconds: int


def parse_session_config(metadata: str) -> SessionConfig:
    """Only explicit, bounded voice dispatches may open a model connection."""
    try:
        data = json.loads(metadata)
    except (json.JSONDecodeError, TypeError) as error:
        raise ValueError("Invalid agent dispatch metadata") from error

    if not isinstance(data, dict):
        raise ValueError("Agent dispatch metadata must be an object")

    if data.get("mode") == "connectivity-check":
        return SessionConfig(connectivity_check=True, max_duration_seconds=0)

    duration = data.get("max_duration_seconds")
    if data.get("mode") != "voice" or type(duration) is not int or not 1 <= duration <= 600:
        raise ValueError("Voice dispatch requires a duration between 1 and 600 seconds")

    return SessionConfig(connectivity_check=False, max_duration_seconds=duration)
