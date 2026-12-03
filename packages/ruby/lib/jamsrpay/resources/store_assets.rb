# frozen_string_literal: true

module JamsrPay
  module Resources
    class StoreAssets
      def initialize(http)
        @http = http
      end

      def list(store_id, options: {})
        id = HttpClient.require_path_param(store_id, "store_id")
        resp = @http.request_json(
          method: "GET",
          path: "/v1/store-assets/#{id}",
          requires_auth: false,
          options: options
        )
        resp.is_a?(Hash) && resp["store_assets"].is_a?(Array) ? resp["store_assets"] : []
      end
    end
  end
end
