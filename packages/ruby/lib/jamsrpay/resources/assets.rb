# frozen_string_literal: true

module JamsrPay
  module Resources
    class Assets
      def initialize(http)
        @http = http
      end

      def list(options: {})
        resp = @http.request_json(
          method: "GET",
          path: "/v1/assets",
          requires_auth: false,
          options: options
        )
        resp.is_a?(Hash) && resp["assets"].is_a?(Array) ? resp["assets"] : []
      end

      def get(asset_id, options: {})
        id = HttpClient.require_path_param(asset_id, "asset_id")
        @http.request_json(
          method: "GET",
          path: "/v1/assets/#{id}",
          requires_auth: false,
          options: options
        )
      end
    end
  end
end
