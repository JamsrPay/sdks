# jamsrpay-java (Java 17+ & Kotlin JVM)

Official zero-dependency JVM SDK for the **JamsrPay** cryptocurrency payment gateway (`java.net.http.HttpClient`, `javax.crypto.Mac`, `MessageDigest.isEqual`). Works cleanly in both Java and Kotlin services.

## Quick Start (Java)

```java
import com.jamsrpay.JamsrPayClient;
import com.jamsrpay.model.*;
import com.jamsrpay.webhooks.Webhooks;

JamsrPayClient client = JamsrPayClient.builder()
    .apiKey(System.getenv("JAMSRPAY_API_KEY"))
    .build();

PaymentIntent intent = client.paymentIntents().create(
    CreatePaymentIntentRequest.builder()
        .pricingAmount("49.99")
        .pricingCurrency(FiatCurrencyId.USD.name())
        .paymentTitle("Order #1042")
        .build()
);

Invoice invoice = client.paymentIntents().createInvoice(
    intent.id(),
    new CreateInvoiceForPaymentIntentRequest(AssetId.USDT, NetworkId.TRON_MAINNET)
);
```

## Quick Start (Kotlin)

```kotlin
val client = JamsrPayClient.builder()
    .apiKey(System.getenv("JAMSRPAY_API_KEY"))
    .build()

val assets = client.assets().list()
val event = client.webhooks().constructEvent(rawBody, headersMap, webhookSecret)
```

## Compile & Run Tests

```bash
javac --release 17 -d /tmp/jamsrpay-java-classes $(find src -name '*.java')
java -cp /tmp/jamsrpay-java-classes com.jamsrpay.ConformanceAndClientTest
```
