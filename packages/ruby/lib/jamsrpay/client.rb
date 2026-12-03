# frozen_string_literal: true

module JamsrPay
  class Client
    attr_reader :environment, :base_url, :invoices, :payment_intents, :assets, :store_assets

    def initialize(
      api_key: nil,
      environment: nil,
      base_url: nil,
      timeout_seconds: Config::DEFAULT_TIMEOUT_SECONDS,
      max_retries: Config::DEFAULT_MAX_RETRIES,
      auto_idempotency: true,
      default_headers: nil,
      user_agent: nil,
      transport: nil,
      sleep_fn: nil
    )
      resolved = Config.resolve(
        api_key: api_key,
        environment: environment,
        base_url: base_url,
        timeout_seconds: timeout_seconds,
        max_retries: max_retries,
        auto_idempotency: auto_idempotency,
        default_headers: default_headers,
        user_agent: user_agent
      )
      @environment = resolved[:environment]
      @base_url = resolved[:base_url]

      http = HttpClient.new(resolved, transport: transport, sleep_fn: sleep_fn)
      @invoices = Resources::Invoices.new(http)
      @payment_intents = Resources::PaymentIntents.new(http)
      @assets = Resources::Assets.new(http)
      @store_assets = Resources::StoreAssets.new(http)
    end

    def webhooks
      JamsrPay::Webhooks
    end
  end
end
