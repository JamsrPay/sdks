# frozen_string_literal: true

require "json"
require "minitest/autorun"
require "jamsrpay"

class MockTransport
  attr_reader :requests

  def initialize(&handler)
    @handler = handler
    @requests = []
  end

  def send(method:, url:, headers:, body:, timeout_seconds:)
    @requests << { method: method, url: url, headers: headers, body: body }
    @handler.call(method, url, headers, body)
  end
end

class TestClient < Minitest::Test
  def test_config_inference_and_validation
    live = JamsrPay::Client.new(api_key: "apisec_live_abc")
    assert_equal "production", live.environment
    assert_equal JamsrPay::Config::ENVIRONMENT_BASE_URLS["production"], live.base_url

    sb = JamsrPay::Client.new(api_key: "apisec_test_xyz")
    assert_equal "sandbox", sb.environment

    assert_raises(JamsrPay::ConfigError) do
      JamsrPay::Client.new(api_key: "apisec_test_1", environment: "production")
    end
    assert_raises(JamsrPay::ConfigError) do
      JamsrPay::Client.new(api_key: "unknown_prefix")
    end
  end

  def test_retries_409_and_resources
    attempts = 0
    transport = MockTransport.new do |method, url, _headers, _body|
      if method == "POST" && url.end_with?("/v1/invoices")
        attempts += 1
        if attempts == 1
          JamsrPay::HttpClient::HttpResponse.new(
            status: 409,
            headers: { "Retry-After" => "0" },
            body: '{"status":409,"title":"Conflict","detail":"In flight","code":"IDEMPOTENCY_IN_PROGRESS"}'
          )
        else
          JamsrPay::HttpClient::HttpResponse.new(
            status: 201,
            headers: {},
            body: '{"id":"inv_1","store_id":"str_1","status":"AWAITING_PAYMENT","asset_id":"USDT","network_id":"TRON_MAINNET","transactions":[],"checkout_url":"x"}'
          )
        end
      elsif url.end_with?("/v1/assets")
        JamsrPay::HttpClient::HttpResponse.new(status: 200, headers: {}, body: '{"assets":[{"id":"USDT","symbol":"USDT","name":"Tether","type":"TOKEN","status":"ACTIVE","logo":"x"}]}')
      elsif url.end_with?("/v1/store-assets/store_123")
        JamsrPay::HttpClient::HttpResponse.new(status: 200, headers: {}, body: '{"store_assets":[{"asset_id":"USDT","network_id":"TRON_MAINNET"}]}')
      elsif method == "POST" && url.end_with?("/v1/payment-intents")
        JamsrPay::HttpClient::HttpResponse.new(status: 201, headers: {}, body: '{"id":"pi_1","store_id":"str_1","pricing_currency":"USD","status":"AWAITING_PAYMENT","checkout_url":"x"}')
      else
        JamsrPay::HttpClient::HttpResponse.new(status: 201, headers: {}, body: '{"id":"inv_2","store_id":"str_1","status":"AWAITING_PAYMENT","asset_id":"BTC","network_id":"BTC_TESTNET","transactions":[],"checkout_url":"x"}')
      end
    end

    client = JamsrPay::Client.new(api_key: "apisec_test_rb", transport: transport, sleep_fn: ->(_s) {})
    inv = client.invoices.create(
      pricing_amount: "100.50",
      pricing_currency: JamsrPay::FiatCurrencyId::USD,
      asset_id: JamsrPay::AssetId::USDT,
      network_id: JamsrPay::NetworkId::TRON_MAINNET
    )
    assert_equal "inv_1", inv["id"]
    assert_equal 2, attempts
    assert_equal transport.requests[0][:headers]["Idempotency-Key"], transport.requests[1][:headers]["Idempotency-Key"]

    pi = client.payment_intents.create(pricing_amount: "49.99", pricing_currency: "USD")
    assert_equal "pi_1", pi["id"]

    public_client = JamsrPay::Client.new(environment: "sandbox", transport: transport, sleep_fn: ->(_s) {})
    assert_raises(JamsrPay::ConfigError) do
      public_client.invoices.create(
        pricing_amount: "10",
        pricing_currency: "USD",
        asset_id: "USDT",
        network_id: "TRON_MAINNET"
      )
    end

    assert_equal "inv_2", public_client.payment_intents.create_invoice("pi_1", asset_id: "BTC", network_id: "BTC_TESTNET")["id"]
    assert_equal "USDT", public_client.assets.list[0]["id"]
    assert_equal "TRON_MAINNET", public_client.store_assets.list("store_123")[0]["network_id"]
  end
end
