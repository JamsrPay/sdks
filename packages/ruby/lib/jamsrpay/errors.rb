# frozen_string_literal: true

require "time"

module JamsrPay
  class Error < StandardError
    attr_reader :code

    def initialize(message, code: "JAMSRPAY_ERROR")
      super(message)
      @code = code
    end
  end

  class ConfigError < Error
    def initialize(message, code: "CONFIG_ERROR")
      super(message, code: code)
    end
  end

  class NetworkError < Error
    attr_reader :is_timeout

    def initialize(message, is_timeout: false)
      super(message, code: is_timeout ? "REQUEST_TIMEOUT" : "NETWORK_ERROR")
      @is_timeout = is_timeout
    end
  end

  class WebhookError < Error
    SIGNATURE_MISSING = "WEBHOOK_SIGNATURE_MISSING"
    SIGNATURE_INVALID_FORMAT = "WEBHOOK_SIGNATURE_INVALID_FORMAT"
    TIMESTAMP_EXPIRED = "WEBHOOK_TIMESTAMP_EXPIRED"
    SIGNATURE_MISMATCH = "WEBHOOK_SIGNATURE_MISMATCH"
    INVALID_PAYLOAD = "WEBHOOK_INVALID_PAYLOAD"

    def initialize(message, code:)
      super(message, code: code)
    end
  end

  class ApiError < Error
    attr_reader :status, :title, :detail, :type, :field, :request_id, :retryable, :retry_after_seconds, :raw_body

    def initialize(
      message:,
      status:,
      code:,
      title: nil,
      detail: nil,
      type: nil,
      field: nil,
      request_id: nil,
      retryable: nil,
      retry_after_seconds: nil,
      raw_body: nil
    )
      super(message, code: code)
      @status = status
      @title = title
      @detail = detail
      @type = type
      @field = field
      @request_id = request_id
      @retryable = retryable.nil? ? self.class.retryable_status?(status) : retryable
      @retry_after_seconds = retry_after_seconds
      @raw_body = raw_body
    end

    def self.retryable_status?(status)
      status == 409 || status == 429 || status >= 500
    end

    def self.parse_retry_after_seconds(header)
      return nil if header.nil?

      trimmed = header.to_s.strip
      return nil if trimmed.empty?
      return trimmed.to_i if trimmed.match?(/\A\d+\z/)

      begin
        parsed = Time.httpdate(trimmed)
        delta = (parsed - Time.now.utc).ceil
        delta.negative? ? 0 : delta
      rescue ArgumentError
        nil
      end
    end

    def self.from_response(http_status:, headers:, body:)
      hdr_req_id = non_empty_str(header_ci(headers, "x-request-id"))
      retry_after = parse_retry_after_seconds(header_ci(headers, "retry-after"))

      if body.is_a?(Hash)
        status = body["status"].is_a?(Integer) ? body["status"] : http_status
        code = non_empty_str(body["code"]) || "HTTP_#{status}"
        title = non_empty_str(body["title"])
        detail = non_empty_str(body["detail"])
        body_msg = non_empty_str(body["message"])
        type_uri = non_empty_str(body["type"])
        field = non_empty_str(body["field"])
        request_id = non_empty_str(body["request_id"]) || hdr_req_id
        message = detail || body_msg || title || "JamsrPay API error (#{status})"

        return new(
          message: message,
          status: status,
          code: code,
          title: title,
          detail: detail,
          type: type_uri,
          field: field,
          request_id: request_id,
          retryable: retryable_status?(status),
          retry_after_seconds: retry_after,
          raw_body: body
        )
      end

      text = non_empty_str(body)
      new(
        message: text || "JamsrPay API error (#{http_status})",
        status: http_status,
        code: "HTTP_#{http_status}",
        request_id: hdr_req_id,
        retryable: retryable_status?(http_status),
        retry_after_seconds: retry_after,
        raw_body: body
      )
    end

    def self.header_ci(headers, target)
      return nil unless headers.is_a?(Hash)

      lower = target.downcase
      headers.each do |k, v|
        next unless k.to_s.downcase == lower
        return v.is_a?(Array) ? v.first : v
      end
      nil
    end
    private_class_method :header_ci

    def self.non_empty_str(val)
      return nil unless val.is_a?(String)
      val.strip.empty? ? nil : val
    end
    private_class_method :non_empty_str
  end
end
