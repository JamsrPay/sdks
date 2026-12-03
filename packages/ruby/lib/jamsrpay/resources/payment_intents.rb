# frozen_string_literal: true

module JamsrPay
  module Resources
    class PaymentIntents
      def initialize(http)
        @http = http
      end

      def create(
        pricing_amount:,
        pricing_currency:,
        external_id: nil,
        redirect_url: nil,
        payment_title: nil,
        description: nil,
        options: {}
      )
        payload = {
          pricing_amount: pricing_amount,
          pricing_currency: pricing_currency
        }
        payload[:external_id] = external_id unless external_id.nil?
        payload[:redirect_url] = redirect_url unless redirect_url.nil?
        payload[:payment_title] = payment_title unless payment_title.nil?
        payload[:description] = description unless description.nil?

        @http.request_json(
          method: "POST",
          path: "/v1/payment-intents",
          body: payload,
          requires_auth: true,
          supports_idempotency: true,
          options: options
        )
      end

      def get(payment_intent_id, options: {})
        id = HttpClient.require_path_param(payment_intent_id, "payment_intent_id")
        @http.request_json(
          method: "GET",
          path: "/v1/payment-intents/#{id}",
          requires_auth: false,
          options: options
        )
      end

      def create_invoice(payment_intent_id, asset_id:, network_id:, options: {})
        id = HttpClient.require_path_param(payment_intent_id, "payment_intent_id")
        @http.request_json(
          method: "POST",
          path: "/v1/payment-intents/#{id}/invoices",
          body: { asset_id: asset_id, network_id: network_id },
          requires_auth: false,
          supports_idempotency: true,
          options: options
        )
      end
    end
  end
end
