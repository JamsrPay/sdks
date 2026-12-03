# frozen_string_literal: true

require "json"
require "openssl"

module JamsrPay
  module Webhooks
    DEFAULT_TOLERANCE_SECONDS = 300
    VALID_EVENT_TYPES = %w[
      invoice.created
      invoice.payment_detected
      invoice.confirmation_started
      invoice.paid
      invoice.expired
    ].freeze

    module_function

    def extract_signature_header(headers_or_signature)
      return headers_or_signature.strip if headers_or_signature.is_a?(String)
      return "" unless headers_or_signature.is_a?(Hash)

      headers_or_signature.each do |k, v|
        next unless k.to_s.downcase == "webhook-signature"

        return v.strip if v.is_a?(String)
        return v.first.strip if v.is_a?(Array) && v.first.is_a?(String)
      end
      ""
    end

    def parse_signature_header(header_value)
      trimmed = header_value.to_s.strip
      raise WebhookError.new("Missing Webhook-Signature header.", code: WebhookError::SIGNATURE_MISSING) if trimmed.empty?

      timestamp = nil
      signatures = []

      trimmed.split(",").each do |part|
        eq = part.index("=")
        next if eq.nil? || eq <= 0

        key = part.slice(0, eq).strip
        val = part.slice(eq + 1, part.length - eq - 1).to_s.strip
        if key == "t" && val.match?(/\A\d+\z/)
          timestamp = val.to_i
        elsif key == "v1" && val.match?(/\A[0-9a-fA-F]{64}\z/)
          signatures << val.downcase
        end
      end

      if timestamp.nil? || signatures.empty?
        raise WebhookError.new(
          "Malformed Webhook-Signature header. Expected `t={unix_timestamp},v1={sha256_hex}`.",
          code: WebhookError::SIGNATURE_INVALID_FORMAT
        )
      end

      { timestamp: timestamp, signatures: signatures }
    end

    def sign_payload(raw_body:, secret:, timestamp: nil)
      raise ConfigError, "Webhook secret cannot be empty" if secret.to_s.empty?

      ts = timestamp.nil? ? Time.now.to_i : Integer(timestamp)
      payload = "#{ts}.".b + raw_body.to_s.b
      digest = OpenSSL::HMAC.hexdigest("SHA256", secret.b, payload)
      "t=#{ts},v1=#{digest}"
    end

    def secure_compare(a, b)
      return false unless a.bytesize == b.bytesize
      if OpenSSL.respond_to?(:fixed_length_secure_compare)
        return OpenSSL.fixed_length_secure_compare(a, b)
      end

      l = a.unpack("C*")
      res = 0
      b.each_byte { |byte| res |= byte ^ l.shift }
      res.zero?
    end

    def verify_signature(
      raw_body:,
      headers_or_signature:,
      secret:,
      tolerance_seconds: DEFAULT_TOLERANCE_SECONDS,
      now_timestamp: nil
    )
      raise ConfigError, "Webhook secret cannot be empty" if secret.to_s.empty?

      tol = Integer(tolerance_seconds)
      raise ConfigError, "tolerance_seconds cannot be negative" if tol.negative?

      header_val = extract_signature_header(headers_or_signature)
      parsed = parse_signature_header(header_val)

      if tol.positive?
        now_ts = now_timestamp.nil? ? Time.now.to_i : Integer(now_timestamp)
        if (now_ts - parsed[:timestamp]).abs > tol
          raise WebhookError.new(
            "Webhook timestamp #{parsed[:timestamp]} exceeds #{tol}s tolerance window (now=#{now_ts}).",
            code: WebhookError::TIMESTAMP_EXPIRED
          )
        end
      end

      payload = "#{parsed[:timestamp]}.".b + raw_body.to_s.b
      expected = OpenSSL::HMAC.hexdigest("SHA256", secret.b, payload)

      parsed[:signatures].each do |candidate|
        return parsed if secure_compare(expected, candidate)
      end

      raise WebhookError.new(
        "Webhook signature verification failed for all provided v1 signatures.",
        code: WebhookError::SIGNATURE_MISMATCH
      )
    end

    def construct_event(
      raw_body:,
      headers_or_signature:,
      secret:,
      tolerance_seconds: DEFAULT_TOLERANCE_SECONDS,
      now_timestamp: nil
    )
      verify_signature(
        raw_body: raw_body,
        headers_or_signature: headers_or_signature,
        secret: secret,
        tolerance_seconds: tolerance_seconds,
        now_timestamp: now_timestamp
      )

      begin
        parsed = JSON.parse(raw_body.to_s)
      rescue JSON::ParserError => e
        raise WebhookError.new("Webhook body is not valid JSON: #{e.message}", code: WebhookError::INVALID_PAYLOAD)
      end

      unless parsed.is_a?(Hash) && VALID_EVENT_TYPES.include?(parsed["type"]) && parsed["data"].is_a?(Hash)
        raise WebhookError.new(
          "Webhook JSON payload does not match expected `{ type, data }` event contract.",
          code: WebhookError::INVALID_PAYLOAD
        )
      end

      parsed
    end
  end
end
