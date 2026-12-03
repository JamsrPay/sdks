# frozen_string_literal: true

module JamsrPay
  module Config
    ENVIRONMENT_BASE_URLS = {
      "production" => "https://api.jamsrpay.cloud",
      "sandbox" => "https://api-sandbox.jamsrpay.cloud"
    }.freeze

    LIVE_API_KEY_PREFIX = "apisec_live_"
    TEST_API_KEY_PREFIX = "apisec_test_"

    DEFAULT_TIMEOUT_SECONDS = 30.0
    DEFAULT_MAX_RETRIES = 2

    def self.infer_environment_from_api_key(api_key)
      return nil if api_key.nil?
      return "production" if api_key.start_with?(LIVE_API_KEY_PREFIX)
      return "sandbox" if api_key.start_with?(TEST_API_KEY_PREFIX)

      nil
    end

    def self.resolve(
      api_key: nil,
      environment: nil,
      base_url: nil,
      timeout_seconds: DEFAULT_TIMEOUT_SECONDS,
      max_retries: DEFAULT_MAX_RETRIES,
      auto_idempotency: true,
      default_headers: nil,
      user_agent: nil
    )
      cleaned_key = nil
      unless api_key.nil?
        trimmed = api_key.to_s.strip
        if trimmed.empty? && api_key.to_s != ""
          raise ConfigError, "api_key cannot be empty or whitespace"
        end
        cleaned_key = trimmed unless trimmed.empty?
      end

      env_str = environment.nil? ? nil : environment.to_s
      if !env_str.nil? && !ENVIRONMENT_BASE_URLS.key?(env_str)
        raise ConfigError, "Unsupported environment '#{env_str}'. Expected 'production' or 'sandbox'."
      end

      cleaned_base_url = nil
      unless base_url.nil?
        cleaned_base_url = base_url.to_s.strip.sub(%r{/+\z}, "")
        raise ConfigError, "base_url cannot be empty or whitespace" if cleaned_base_url.empty?
      end

      inferred = infer_environment_from_api_key(cleaned_key)

      if !inferred.nil? && !env_str.nil? && inferred != env_str && cleaned_base_url.nil?
        raise ConfigError, "API key prefix implies '#{inferred}', which conflicts with explicit '#{env_str}'."
      end

      if !cleaned_key.nil? && inferred.nil? && env_str.nil? && cleaned_base_url.nil?
        raise ConfigError, "Unrecognized api_key prefix. Expected apisec_live_* or apisec_test_*, or set environment/base_url."
      end

      resolved_env = env_str || inferred || "production"
      resolved_base_url = cleaned_base_url || ENVIRONMENT_BASE_URLS.fetch(resolved_env)

      timeout_val = Float(timeout_seconds)
      raise ConfigError, "timeout_seconds must be positive" unless timeout_val.finite? && timeout_val.positive?

      retries_val = Integer(max_retries)
      raise ConfigError, "max_retries must be non-negative" if retries_val.negative?

      {
        api_key: cleaned_key,
        environment: resolved_env,
        base_url: resolved_base_url,
        timeout_seconds: timeout_val,
        max_retries: retries_val,
        auto_idempotency: !!auto_idempotency,
        default_headers: (default_headers || {}).transform_keys(&:to_s).transform_values(&:to_s),
        user_agent: user_agent || "jamsrpay-ruby/#{JamsrPay::VERSION}"
      }
    end
  end
end
