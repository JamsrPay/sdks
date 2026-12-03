# frozen_string_literal: true

require "json"
require "minitest/autorun"
require "jamsrpay"

SDKS_ROOT = File.expand_path("../../..", __dir__)

def load_sdk_json(rel)
  JSON.parse(File.read(File.join(SDKS_ROOT, rel), encoding: "UTF-8"))
end

class TestFixtures < Minitest::Test
  def assert_nullable(expected, actual, msg)
    if expected.nil?
      assert_nil actual, msg
    else
      assert_equal expected, actual, msg
    end
  end

  def test_webhook_signature_fixtures
    fixture = load_sdk_json("fixtures/webhook-signatures.json")
    assert fixture["cases"].length >= 8

    fixture["cases"].each do |c|
      if c["expectedValid"]
        ev = JamsrPay::Webhooks.construct_event(
          raw_body: c["rawBody"],
          headers_or_signature: { "Webhook-Signature" => c["signatureHeader"] },
          secret: c["secret"],
          tolerance_seconds: c["toleranceSeconds"],
          now_timestamp: c["nowTimestamp"]
        )
        assert_equal c["expectedEventType"], ev["type"], c["name"]
      else
        err = assert_raises(JamsrPay::WebhookError, c["name"]) do
          JamsrPay::Webhooks.construct_event(
            raw_body: c["rawBody"],
            headers_or_signature: c["signatureHeader"],
            secret: c["secret"],
            tolerance_seconds: c["toleranceSeconds"],
            now_timestamp: c["nowTimestamp"]
          )
        end
        assert_equal c["expectedErrorCode"], err.code, c["name"]
      end
    end

    body = '{"type":"invoice.expired","data":{"invoice_id":"inv_1","store_id":"str_1"}}'
    sig = JamsrPay::Webhooks.sign_payload(raw_body: body, secret: "whsec_test_rb", timestamp: 1764768000)
    ev = JamsrPay::Webhooks.construct_event(raw_body: body, headers_or_signature: sig, secret: "whsec_test_rb", now_timestamp: 1764768005)
    assert_equal "invoice.expired", ev["type"]
  end

  def test_problem_details_and_money_fixtures
    problems = load_sdk_json("fixtures/problem-details.json")
    problems["cases"].each do |c|
      err = JamsrPay::ApiError.from_response(
        http_status: c["httpStatus"],
        headers: c["headers"],
        body: c["body"]
      )
      exp = c["expected"]
      assert_equal exp["status"], err.status, c["name"]
      assert_equal exp["code"], err.code, c["name"]
      assert_equal exp["message"], err.message, c["name"]
      assert_nullable exp["title"], err.title, c["name"]
      assert_nullable exp["type"], err.type, c["name"]
      assert_nullable exp["field"], err.field, c["name"]
      assert_nullable exp["requestId"], err.request_id, c["name"]
      assert_equal exp["retryable"], err.retryable, c["name"]
      assert_nullable exp["retryAfterSeconds"], err.retry_after_seconds, c["name"]
    end

    money = load_sdk_json("fixtures/money-serialization.json")
    money["cases"].each do |c|
      rt = JSON.parse(JSON.generate(c["json"]))
      assert_equal c["expected"]["atomic"], rt["atomic"], c["name"]
    end
  end

  def test_openapi_enums_match
    spec = load_sdk_json("specs/public.openapi.json")
    schemas = spec.fetch("components").fetch("schemas")

    assert_equal schemas["AssetId"]["enum"].sort, JamsrPay::AssetId::ALL.sort
    assert_equal schemas["FiatCurrencyId"]["enum"].sort, JamsrPay::FiatCurrencyId::ALL.sort
    assert_equal schemas["NetworkId"]["enum"].sort, JamsrPay::NetworkId::ALL.sort
    assert_equal schemas["InvoiceStatus"]["enum"].sort, JamsrPay::InvoiceStatus::ALL.sort
    assert_equal schemas["InvoiceAdditionalStatus"]["enum"].sort, JamsrPay::InvoiceAdditionalStatus::ALL.sort
    assert_equal schemas["PaymentIntentStatus"]["enum"].sort, JamsrPay::PaymentIntentStatus::ALL.sort
    assert_equal schemas["AssetTypeDto"]["enum"].sort, JamsrPay::AssetType::ALL.sort
    assert_equal schemas["AssetStatusDto"]["enum"].sort, JamsrPay::AssetStatus::ALL.sort
  end
end
