# frozen_string_literal: true

require "json"
require "net/http"
require "securerandom"
require "uri"

module JamsrPay
  class HttpClient
    MAX_IDEMPOTENCY_KEY_LEN = 256
    MAX_RETRY_DELAY_SECONDS = 30.0
    BASE_RETRY_DELAY_SECONDS = 0.25

    HttpResponse = Struct.new(:status, :headers, :body, keyword_init: true)

    def initialize(config, transport: nil, sleep_fn: nil)
      @config = config
      @transport = transport
      @sleep_fn = sleep_fn || Kernel.method(:sleep)
    end

    def self.require_path_param(value, name)
      trimmed = value.to_s.strip
      raise ConfigError, "#{name} is required and cannot be empty" if trimmed.empty?

      URI.encode_www_form_component(trimmed).gsub("+", "%20")
    end

    def request_json(
      method:,
      path:,
      body: nil,
      requires_auth: false,
      supports_idempotency: false,
      options: {}
    )
      opts = options || {}
      headers, url, serialized, idem_key, timeout_s = prepare_request(
        method: method,
        path: path,
        body: body,
        accept: "application/json",
        requires_auth: requires_auth,
        supports_idempotency: supports_idempotency,
        options: opts
      )

      can_retry = method == "GET" || !idem_key.nil?
      max_attempts = can_retry ? (1 + @config[:max_retries]) : 1

      max_attempts.times do |attempt|
        begin
          resp = send_once(method: method, url: url, headers: headers, body: serialized, timeout_s: timeout_s)
        rescue NetworkError
          if can_retry && attempt + 1 < max_attempts
            @sleep_fn.call(retry_delay(attempt, nil))
            next
          end
          raise
        end

        if resp.status >= 200 && resp.status < 300
          return nil if resp.status == 204 || resp.body.to_s.strip.empty?

          begin
            return JSON.parse(resp.body)
          rescue JSON::ParserError => e
            raise NetworkError, "Failed parsing JSON from #{method} #{path}: #{e.message}"
          end
        end

        api_err = ApiError.from_response(
          http_status: resp.status,
          headers: resp.headers,
          body: decode_error_body(resp.body)
        )
        if can_retry && attempt + 1 < max_attempts && ApiError.retryable_status?(resp.status)
          @sleep_fn.call(retry_delay(attempt, api_err.retry_after_seconds))
          next
        end
        raise api_err
      end
    end

    def stream_sse(path:, options: {}, &block)
      headers, url, _serialized, _idem, timeout_s = prepare_request(
        method: "GET",
        path: path,
        body: nil,
        accept: "text/event-stream",
        requires_auth: false,
        supports_idempotency: false,
        options: options || {}
      )

      parser = SseParser.new
      err_chunks = +""
      stopped = false

      meta = stream_once(url: url, headers: headers, timeout_s: timeout_s) do |chunk|
        err_chunks << chunk
        next if stopped

        parser.feed(chunk).each do |event|
          result = block.call(event)
          if result == :stop
            stopped = true
            break
          end
        end
      end

      if meta[:status] < 200 || meta[:status] >= 300
        raise ApiError.from_response(
          http_status: meta[:status],
          headers: meta[:headers],
          body: decode_error_body(err_chunks)
        )
      end

      return if stopped

      parser.flush.each do |event|
        break if block.call(event) == :stop
      end
    end

    private

    def prepare_request(method:, path:, body:, accept:, requires_auth:, supports_idempotency:, options:)
      if requires_auth && @config[:api_key].nil?
        raise ConfigError, "An API key is required for #{method} #{path}"
      end

      timeout_s = options.key?(:timeout_seconds) && !options[:timeout_seconds].nil? ? Float(options[:timeout_seconds]) : @config[:timeout_seconds]
      raise ConfigError, "timeout_seconds must be positive" unless timeout_s.finite? && timeout_s.positive?

      idem_key = nil
      if options.key?(:idempotency_key) && !options[:idempotency_key].nil?
        explicit = options[:idempotency_key].to_s
        if explicit.empty? || explicit.bytesize > MAX_IDEMPOTENCY_KEY_LEN
          raise ConfigError, "idempotency_key must be between 1 and #{MAX_IDEMPOTENCY_KEY_LEN} characters"
        end
        idem_key = explicit
      elsif supports_idempotency && @config[:auto_idempotency]
        idem_key = SecureRandom.uuid
      end

      headers = @config[:default_headers].dup
      headers["Accept"] = accept
      headers["User-Agent"] = @config[:user_agent]
      headers["x-api-key"] = @config[:api_key] unless @config[:api_key].nil?
      headers["Idempotency-Key"] = idem_key unless idem_key.nil?
      if options[:headers].is_a?(Hash)
        options[:headers].each { |k, v| headers[k.to_s] = v.to_s }
      end

      serialized = nil
      unless body.nil?
        headers["Content-Type"] = "application/json"
        serialized = JSON.generate(body)
      end

      normalized_path = path.start_with?("/") ? path : "/#{path}"
      [headers, "#{@config[:base_url]}#{normalized_path}", serialized, idem_key, timeout_s]
    end

    def send_once(method:, url:, headers:, body:, timeout_s:)
      if @transport
        return @transport.send(method: method, url: url, headers: headers, body: body, timeout_seconds: timeout_s)
      end

      uri = URI.parse(url)
      http = Net::HTTP.new(uri.host, uri.port)
      http.use_ssl = uri.scheme == "https"
      http.open_timeout = [timeout_s, 10.0].min
      http.read_timeout = timeout_s

      req_class = method == "POST" ? Net::HTTP::Post : Net::HTTP::Get
      req = req_class.new(uri.request_uri, headers)
      req.body = body unless body.nil?

      resp = http.request(req)
      resp_headers = {}
      resp.each_header { |k, v| resp_headers[k] = v }
      HttpResponse.new(status: resp.code.to_i, headers: resp_headers, body: resp.body.to_s)
    rescue Net::OpenTimeout, Net::ReadTimeout, Timeout::Error => e
      raise NetworkError.new("Request timed out (#{method} #{url}): #{e.message}", is_timeout: true)
    rescue StandardError => e
      raise e if e.is_a?(Error)

      raise NetworkError.new("Network request failed (#{method} #{url}): #{e.message}", is_timeout: false)
    end

    def stream_once(url:, headers:, timeout_s:, &on_chunk)
      if @transport
        return @transport.stream(url: url, headers: headers, timeout_seconds: timeout_s, &on_chunk)
      end

      uri = URI.parse(url)
      http = Net::HTTP.new(uri.host, uri.port)
      http.use_ssl = uri.scheme == "https"
      http.open_timeout = [timeout_s, 10.0].min
      http.read_timeout = timeout_s

      req = Net::HTTP::Get.new(uri.request_uri, headers)
      status = 0
      resp_headers = {}

      http.request(req) do |resp|
        status = resp.code.to_i
        resp.each_header { |k, v| resp_headers[k] = v }
        resp.read_body { |chunk| on_chunk.call(chunk) }
      end

      { status: status, headers: resp_headers }
    rescue Net::OpenTimeout, Net::ReadTimeout, Timeout::Error => e
      raise NetworkError.new("SSE timed out (#{url}): #{e.message}", is_timeout: true)
    rescue StandardError => e
      raise e if e.is_a?(Error)

      raise NetworkError.new("SSE request failed (#{url}): #{e.message}", is_timeout: false)
    end

    def decode_error_body(raw)
      return nil if raw.nil? || raw.to_s.strip.empty?

      JSON.parse(raw)
    rescue JSON::ParserError
      raw
    end

    def retry_delay(attempt, retry_after_seconds)
      if !retry_after_seconds.nil? && retry_after_seconds >= 0
        return [retry_after_seconds.to_f, MAX_RETRY_DELAY_SECONDS].min
      end

      exp = [BASE_RETRY_DELAY_SECONDS * (2**attempt), MAX_RETRY_DELAY_SECONDS].min
      [exp + rand * 0.1, MAX_RETRY_DELAY_SECONDS].min
    end
  end
end
