# frozen_string_literal: true

require "minitest/autorun"
require "jamsrpay"

class MockSseTransport
  def initialize(status:, chunks:, headers: {})
    @status = status
    @chunks = chunks
    @headers = headers
  end

  def stream(url:, headers:, timeout_seconds:, &on_chunk)
    @chunks.each { |c| on_chunk.call(c) }
    { status: @status, headers: @headers }
  end
end

class TestSse < Minitest::Test
  def test_chunked_sse_and_early_stop
    frame1 = "event: invoice.update\ndata: {\"invoice_id\":\"inv_1\",\"status\":\"CONFIRMING\"}\n\n"
    split = frame1.length / 2
    transport = MockSseTransport.new(
      status: 200,
      chunks: [
        ": keep-alive\n\n",
        frame1[0...split],
        frame1[split..-1],
        "event: invoice.update\r\ndata: {\"invoice_id\":\"inv_1\",\"status\":\"PAID\"}\r\n\r\n"
      ]
    )

    client = JamsrPay::Client.new(environment: "sandbox", transport: transport)
    events = client.invoices.stream_events("inv_1")
    assert_equal %w[CONFIRMING PAID], events.map { |e| e["status"] }

    early = []
    client.invoices.stream_events("inv_1") do |ev|
      early << ev["status"]
      :stop
    end
    assert_equal ["CONFIRMING"], early
  end

  def test_sse_404_raises_api_error
    transport = MockSseTransport.new(
      status: 404,
      chunks: ['{"status":404,"title":"Not Found","detail":"Missing","code":"NOT_FOUND"}']
    )
    client = JamsrPay::Client.new(environment: "sandbox", transport: transport)
    err = assert_raises(JamsrPay::ApiError) { client.invoices.stream_events("missing") }
    assert_equal 404, err.status
  end
end
