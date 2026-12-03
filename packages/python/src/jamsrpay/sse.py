from __future__ import annotations

import codecs
import json
from typing import Any, Callable, Iterable, Iterator, Optional, TypeVar

from .config import StreamResponse
from .errors import JamsrPayNetworkError

T = TypeVar("T")


def _parse_event_block(block: str) -> Optional[tuple[str, str]]:
    normalized = block.replace("\r\n", "\n").replace("\r", "\n")
    event_name = ""
    data_lines: list[str] = []

    for line in normalized.split("\n"):
        if not line or line.startswith(":"):
            continue
        if ":" in line:
            field, value = line.split(":", 1)
            if value.startswith(" "):
                value = value[1:]
        else:
            field, value = line, ""

        if field == "event":
            event_name = value
        elif field == "data":
            data_lines.append(value)

    if not data_lines:
        return None
    return (event_name or "message", "\n".join(data_lines))


def _find_boundary(buffer: str) -> Optional[tuple[int, int]]:
    crlf = buffer.find("\r\n\r\n")
    lf = buffer.find("\n\n")
    if crlf == -1 and lf == -1:
        return None
    if crlf != -1 and (lf == -1 or crlf < lf):
        return (crlf, 4)
    return (lf, 2)


def _decode_json_frame(data: str, mapper: Callable[[dict[str, Any]], T]) -> T:
    try:
        payload = json.loads(data)
    except json.JSONDecodeError as exc:
        raise JamsrPayNetworkError(
            f"Invalid JSON payload received in SSE frame: {exc}",
            cause=exc,
        ) from exc
    if not isinstance(payload, dict):
        raise JamsrPayNetworkError("Expected JSON object in SSE event frame.")
    return mapper(payload)


def iter_sse_json_stream(
    stream_response: StreamResponse,
    mapper: Callable[[dict[str, Any]], T],
    accepted_events: Optional[set[str]] = None,
) -> Iterator[T]:
    """Iterates typed JSON objects from a `text/event-stream` HTTP response."""
    allowed = accepted_events if accepted_events is not None else {"invoice.update", "message"}
    decoder = codecs.getincrementaldecoder("utf-8")("strict")
    buffer = ""
    chunks: Iterable[bytes] = stream_response.chunks  # type: ignore[assignment]

    try:
        for raw_chunk in chunks:
            if not raw_chunk:
                continue
            buffer += decoder.decode(raw_chunk, final=False)
            while True:
                boundary = _find_boundary(buffer)
                if boundary is None:
                    break
                idx, sep_len = boundary
                raw_block = buffer[:idx]
                buffer = buffer[idx + sep_len :]
                frame = _parse_event_block(raw_block)
                if frame is None:
                    continue
                event_name, data = frame
                if event_name not in allowed:
                    continue
                yield _decode_json_frame(data, mapper)

        buffer += decoder.decode(b"", final=True)
        trailing = buffer.strip()
        if trailing:
            frame = _parse_event_block(trailing)
            if frame is not None and frame[0] in allowed:
                yield _decode_json_frame(frame[1], mapper)
    except JamsrPayNetworkError:
        raise
    except Exception as exc:
        raise JamsrPayNetworkError(
            f"Failed while reading SSE stream: {exc}",
            cause=exc,
        ) from exc
    finally:
        stream_response.close()
