# frozen_string_literal: true

require_relative "lib/jamsrpay/version"

Gem::Specification.new do |spec|
  spec.name = "jamsrpay"
  spec.version = JamsrPay::VERSION
  spec.authors = ["JamsrPay"]
  spec.email = ["dev@jamsrpay.cloud"]
  spec.summary = "Official zero-dependency Ruby SDK for the JamsrPay cryptocurrency payment gateway."
  spec.homepage = "https://jamsrpay.cloud"
  spec.license = "MIT"
  spec.required_ruby_version = ">= 2.6.0"
  spec.metadata = {
    "homepage_uri" => "https://jamsrpay.cloud",
    "source_code_uri" => "https://github.com/jamsrpay-org/sdks/tree/main/packages/ruby",
    "documentation_uri" => "https://docs.jamsrpay.cloud",
    "bug_tracker_uri" => "https://github.com/jamsrpay-org/sdks/issues",
    "rubygems_mfa_required" => "true"
  }
  spec.files = Dir.glob("lib/**/*.rb") + %w[README.md LICENSE jamsrpay.gemspec]
  spec.require_paths = ["lib"]
end
