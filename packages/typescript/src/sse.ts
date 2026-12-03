import { JamsrPayNetworkError } from "./errors.js";

export interface ServerSentEventFrame {
  event: string;
  data: string;
  id?: string;
}

function parseEventBlock(block: string): ServerSentEventFrame | null {
  const normalized = block.replace(/\r\n/g, "\n").replace(/\r/g, "\n");
  const lines = normalized.split("\n");

  let event = "";
  const dataLines: string[] = [];
  let id: string | undefined;

  for (const line of lines) {
    if (!line || line.startsWith(":")) {
      continue;
    }

    const colonIndex = line.indexOf(":");
    const field = colonIndex === -1 ? line : line.slice(0, colonIndex);
    let value = colonIndex === -1 ? "" : line.slice(colonIndex + 1);
    if (value.startsWith(" ")) {
      value = value.slice(1);
    }

    if (field === "event") {
      event = value;
    } else if (field === "data") {
      dataLines.push(value);
    } else if (field === "id") {
      id = value;
    }
  }

  if (dataLines.length === 0) {
    return null;
  }

  return {
    event: event || "message",
    data: dataLines.join("\n"),
    ...(id !== undefined ? { id } : {}),
  };
}

function findNextEventBoundary(buffer: string): {
  index: number;
  separatorLength: number;
} | null {
  const crlf = buffer.indexOf("\r\n\r\n");
  const lf = buffer.indexOf("\n\n");

  if (crlf === -1 && lf === -1) {
    return null;
  }
  if (crlf !== -1 && (lf === -1 || crlf < lf)) {
    return { index: crlf, separatorLength: 4 };
  }
  return { index: lf, separatorLength: 2 };
}

/** Parses an HTTP `text/event-stream` response body into JSON-decoded events. */
export async function* parseSseJsonStream<T>(
  response: Response,
  acceptedEventNames: ReadonlySet<string> = new Set([
    "invoice.update",
    "message",
  ]),
): AsyncGenerator<T, void, unknown> {
  if (!response.body) {
    throw new JamsrPayNetworkError("SSE response contained an empty body.");
  }

  const reader = response.body.getReader();
  const decoder = new TextDecoder("utf-8");
  let buffer = "";

  try {
    while (true) {
      const { value, done } = await reader.read();
      if (done) {
        break;
      }

      buffer += decoder.decode(value, { stream: true });

      while (true) {
        const boundary = findNextEventBoundary(buffer);
        if (!boundary) {
          break;
        }
        const rawBlock = buffer.slice(0, boundary.index);
        buffer = buffer.slice(boundary.index + boundary.separatorLength);

        const frame = parseEventBlock(rawBlock);
        if (!frame || !acceptedEventNames.has(frame.event)) {
          continue;
        }
        yield parseFrameJson<T>(frame.data);
      }
    }

    buffer += decoder.decode();
    const trailing = buffer.trim();
    if (trailing.length > 0) {
      const frame = parseEventBlock(trailing);
      if (frame && acceptedEventNames.has(frame.event)) {
        yield parseFrameJson<T>(frame.data);
      }
    }
  } catch (error) {
    if (error instanceof JamsrPayNetworkError) {
      throw error;
    }
    throw new JamsrPayNetworkError(
      `Failed while reading SSE stream: ${error instanceof Error ? error.message : String(error)}`,
      { cause: error },
    );
  } finally {
    try {
      await reader.cancel();
    } catch {
      // Ignore reader cancellation errors on closed streams.
    }
  }
}

function parseFrameJson<T>(data: string): T {
  try {
    return JSON.parse(data) as T;
  } catch (error) {
    throw new JamsrPayNetworkError(
      `Invalid JSON payload received in SSE event frame: ${error instanceof Error ? error.message : String(error)}`,
      { cause: error },
    );
  }
}
