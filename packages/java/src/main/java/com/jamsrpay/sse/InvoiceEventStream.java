package com.jamsrpay.sse;

import com.jamsrpay.errors.NetworkException;
import com.jamsrpay.internal.Json;
import com.jamsrpay.model.InvoiceRealtimeEvent;
import java.io.BufferedReader;
import java.io.IOException;
import java.io.InputStream;
import java.io.InputStreamReader;
import java.nio.charset.StandardCharsets;
import java.util.ArrayList;
import java.util.Iterator;
import java.util.List;
import java.util.NoSuchElementException;

public final class InvoiceEventStream implements AutoCloseable, Iterable<InvoiceRealtimeEvent> {
    private final InputStream stream;
    private final BufferedReader reader;
    private boolean closed = false;

    public InvoiceEventStream(InputStream stream) {
        this.stream = stream;
        this.reader = new BufferedReader(new InputStreamReader(stream, StandardCharsets.UTF_8));
    }

    @Override
    public Iterator<InvoiceRealtimeEvent> iterator() {
        return new Iterator<>() {
            private InvoiceRealtimeEvent nextEvent;
            private boolean done = false;

            @Override
            public boolean hasNext() {
                if (nextEvent != null) return true;
                if (done || closed) return false;
                nextEvent = readNextEvent();
                if (nextEvent == null) {
                    done = true;
                    close();
                    return false;
                }
                return true;
            }

            @Override
            public InvoiceRealtimeEvent next() {
                if (!hasNext()) throw new NoSuchElementException();
                InvoiceRealtimeEvent ev = nextEvent;
                nextEvent = null;
                return ev;
            }
        };
    }

    private InvoiceRealtimeEvent readNextEvent() {
        String eventName = "";
        List<String> dataLines = new ArrayList<>();

        try {
            while (true) {
                String line = reader.readLine();
                if (line == null) {
                    if (!dataLines.isEmpty()) {
                        String name = eventName.isEmpty() ? "message" : eventName;
                        if ("invoice.update".equals(name) || "message".equals(name)) {
                            return parseEvent(String.join("\n", dataLines));
                        }
                    }
                    return null;
                }

                if (line.isEmpty()) {
                    if (!dataLines.isEmpty()) {
                        String name = eventName.isEmpty() ? "message" : eventName;
                        String payload = String.join("\n", dataLines);
                        eventName = "";
                        dataLines.clear();
                        if ("invoice.update".equals(name) || "message".equals(name)) {
                            return parseEvent(payload);
                        }
                    } else {
                        eventName = "";
                    }
                    continue;
                }

                if (line.startsWith(":")) {
                    continue;
                }

                int colon = line.indexOf(':');
                String field = colon < 0 ? line : line.substring(0, colon);
                String value = colon < 0 ? "" : line.substring(colon + 1);
                if (value.startsWith(" ")) {
                    value = value.substring(1);
                }

                if ("event".equals(field)) {
                    eventName = value;
                } else if ("data".equals(field)) {
                    dataLines.add(value);
                }
            }
        } catch (IOException e) {
            throw new NetworkException("Failed reading SSE stream: " + e.getMessage(), false, e);
        }
    }

    private static InvoiceRealtimeEvent parseEvent(String json) {
        try {
            return InvoiceRealtimeEvent.fromMap(Json.parseObject(json));
        } catch (Exception e) {
            throw new NetworkException("Invalid JSON in SSE frame: " + e.getMessage(), false, e);
        }
    }

    @Override
    public void close() {
        if (!closed) {
            closed = true;
            try {
                reader.close();
            } catch (IOException ignored) {
                // Ignore close error.
            }
            try {
                stream.close();
            } catch (IOException ignored) {
                // Ignore close error.
            }
        }
    }
}
