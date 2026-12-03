# frozen_string_literal: true

module JamsrPay
  module AssetId
    TRX = "TRX"
    USDT = "USDT"
    BNB = "BNB"
    USDC = "USDC"
    DAI = "DAI"
    EURC = "EURC"
    ETH = "ETH"
    POL = "POL"
    BTC = "BTC"
    LTC = "LTC"
    SOL = "SOL"
    ALL = [TRX, USDT, BNB, USDC, DAI, EURC, ETH, POL, BTC, LTC, SOL].freeze
  end

  module FiatCurrencyId
    USD = "USD"
    EUR = "EUR"
    GBP = "GBP"
    INR = "INR"
    CAD = "CAD"
    CHF = "CHF"
    HKD = "HKD"
    ILS = "ILS"
    JPY = "JPY"
    PHP = "PHP"
    ALL = [USD, EUR, GBP, INR, CAD, CHF, HKD, ILS, JPY, PHP].freeze
  end

  module NetworkId
    TRON_MAINNET = "TRON_MAINNET"
    TRON_NILE = "TRON_NILE"
    BSC_MAINNET = "BSC_MAINNET"
    BSC_TESTNET = "BSC_TESTNET"
    ETH_MAINNET = "ETH_MAINNET"
    ETH_SEPOLIA = "ETH_SEPOLIA"
    POL_MAINNET = "POL_MAINNET"
    POL_AMOY = "POL_AMOY"
    BTC_MAINNET = "BTC_MAINNET"
    BTC_TESTNET = "BTC_TESTNET"
    LTC_MAINNET = "LTC_MAINNET"
    LTC_TESTNET = "LTC_TESTNET"
    SOL_MAINNET = "SOL_MAINNET"
    SOL_DEVNET = "SOL_DEVNET"
    ALL = [
      TRON_MAINNET, TRON_NILE, BSC_MAINNET, BSC_TESTNET, ETH_MAINNET, ETH_SEPOLIA,
      POL_MAINNET, POL_AMOY, BTC_MAINNET, BTC_TESTNET, LTC_MAINNET, LTC_TESTNET,
      SOL_MAINNET, SOL_DEVNET
    ].freeze
  end

  module InvoiceStatus
    AWAITING_PAYMENT = "AWAITING_PAYMENT"
    PAID = "PAID"
    CONFIRMING = "CONFIRMING"
    EXPIRED = "EXPIRED"
    ALL = [AWAITING_PAYMENT, PAID, CONFIRMING, EXPIRED].freeze
  end

  module InvoiceAdditionalStatus
    OVERPAID = "OVERPAID"
    PARTIALLY_PAID = "PARTIALLY_PAID"
    MARKED_PAID = "MARKED_PAID"
    ALL = [OVERPAID, PARTIALLY_PAID, MARKED_PAID].freeze
  end

  module PaymentIntentStatus
    AWAITING_PAYMENT = "AWAITING_PAYMENT"
    SUCCEEDED = "SUCCEEDED"
    EXPIRED = "EXPIRED"
    ALL = [AWAITING_PAYMENT, SUCCEEDED, EXPIRED].freeze
  end

  module AssetType
    NATIVE = "NATIVE"
    TOKEN = "TOKEN"
    ALL = [NATIVE, TOKEN].freeze
  end

  module AssetStatus
    ACTIVE = "ACTIVE"
    DISABLED = "DISABLED"
    DEPRECATED = "DEPRECATED"
    ALL = [ACTIVE, DISABLED, DEPRECATED].freeze
  end
end
