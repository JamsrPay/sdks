import { describe, expect, it } from "bun:test";
import {
  JamsrPay,
  JamsrPayApiError,
  type InvoiceRealtimeEvent,
} from "../src/index.js";

function chunkedSseStream(chunks: string[]): ReadableStream<Uint8Array> {
  const encoder = new TextEncoder();
  return new ReadableStream<Uint8Array>({
    start(controller) {
      for (const chunk of chunks) {
        controller.enqueue(encoder.encode(chunk));
      }
      controller.close();
    },
  });
}

describe("Invoice SSE streaming", () => {
  it("parses chunked invoice.update SSE frames, comments, and CRLF boundaries into camelCase events", async () => {
    const wireEv1 = {
      invoice_id: "inv_1",
      status: "CONFIRMING",
      paid_amount: {
        currency: "USDT",
        decimals: 6,
        atomic: "50000000",
        formatted: "50.000000",
        display: "50.000000 USDT",
      },
      remaining_amount: {
        currency: "USDT",
        decimals: 6,
        atomic: "0",
        formatted: "0.000000",
        display: "0.000000 USDT",
      },
      timestamp: "2026-12-03T13:30:00Z",
    };

    const wireEv2 = {
      invoice_id: "inv_1",
      status: "PAID",
    };

    const raw1 = `event: invoice.update\ndata: ${JSON.stringify(wireEv1)}\n\n`;
    const splitAt = Math.floor(raw1.length / 2);

    const stream = chunkedSseStream([
      ": keep-alive\n\n",
      raw1.slice(0, splitAt),
      raw1.slice(splitAt),
      `event: invoice.update\r\ndata: ${JSON.stringify(wireEv2)}\r\n\r\n`,
    ]);

    const client = new JamsrPay({
      environment: "sandbox",
      fetch: async () =>
        new Response(stream, {
          status: 200,
          headers: { "Content-Type": "text/event-stream" },
        }),
    });

    const events: InvoiceRealtimeEvent[] = [];
    for await (const event of client.invoices.streamEvents("inv_1")) {
      events.push(event);
    }

    expect(events).toEqual([
      {
        invoiceId: "inv_1",
        status: "CONFIRMING",
        paidAmount: wireEv1.paid_amount,
        remainingAmount: wireEv1.remaining_amount,
        timestamp: "2026-12-03T13:30:00Z",
      },
      {
        invoiceId: "inv_1",
        status: "PAID",
      },
    ]);
  });

  it("cancels underlying stream reader on early loop exit", async () => {
    let cancelled = false;
    const encoder = new TextEncoder();
    const stream = new ReadableStream<Uint8Array>({
      start(controller) {
        controller.enqueue(
          encoder.encode(
            'event: invoice.update\ndata: {"invoice_id":"inv_1","status":"AWAITING_PAYMENT"}\n\n',
          ),
        );
      },
      cancel() {
        cancelled = true;
      },
    });

    const client = new JamsrPay({
      environment: "sandbox",
      fetch: async () => new Response(stream, { status: 200 }),
    });

    const received: InvoiceRealtimeEvent[] = [];
    for await (const ev of client.invoices.streamEvents("inv_1")) {
      received.push(ev);
      break;
    }

    expect(received).toHaveLength(1);
    expect(received[0]?.invoiceId).toBe("inv_1");
    expect(cancelled).toBe(true);
  });

  it("throws JamsrPayApiError when SSE endpoint responds with HTTP 404", async () => {
    const client = new JamsrPay({
      environment: "sandbox",
      fetch: async () =>
        new Response(
          JSON.stringify({
            status: 404,
            title: "Not Found",
            detail: "Invoice missing",
            code: "NOT_FOUND",
          }),
          { status: 404 },
        ),
    });

    const iterate = async () => {
      for await (const _ev of client.invoices.streamEvents("missing_id")) {
        // unreachable
      }
    };

    await expect(iterate()).rejects.toBeInstanceOf(JamsrPayApiError);
  });
});
