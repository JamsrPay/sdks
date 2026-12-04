# frozen_string_literal: true

module JamsrPay
  module Resources
    class Invoices
      def initialize(http)
        @http = http
      end

      def create(
        pricing_amount:,
        pricing_currency:,
        asset_id:,
        network_id:,
        redirect_url: nil,
        external_id: nil,
        options: {}
      )
        payload = {
          pricing_amount: pricing_amount,
          pricing_currency: pricing_currency,
          asset_id: asset_id,
          network_id: network_id
        }
        payload[:redirect_url] = redirect_url unless redirect_url.nil?
        payload[:external_id] = external_id unless external_id.nil?

        @http.request_json(
          method: "POST",
          path: "/v1/invoices",
          body: payload,
          requires_auth: true,
          supports_idempotency: true,
          options: options
        )
      end

      def create_for_payment(payment_intent_id, asset_id:, network_id:, options: {})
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

      def get(invoice_id, options: {})
        id = HttpClient.require_path_param(invoice_id, "invoice_id")
        @http.request_json(
          method: "GET",
          path: "/v1/invoices/#{id}",
          requires_auth: false,
          options: options
        )
      end

      def stream_events(invoice_id, options: {}, &block)
        id = HttpClient.require_path_param(invoice_id, "invoice_id")
        if block
          @http.stream_sse(path: "/v1/invoices/#{id}/events", options: options, &block)
          return nil
        end

        collected = []
        @http.stream_sse(path: "/v1/invoices/#{id}/events", options: options) { |ev| collected << ev }
        collected
      end
    end
  end
end
