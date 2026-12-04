# jamsrpay-java (Java 17+ & Kotlin JVM)

Official zero-dependency JVM SDK for the **JamsrPay** cryptocurrency payment gateway (`java.net.http.HttpClient`, `javax.crypto.Mac`, `MessageDigest.isEqual`). Works cleanly in both Java and Kotlin services.

## Installation

**Gradle (Kotlin DSL):**

```kotlin
implementation("io.github.jamsrpay:jamsrpay-java:0.1.0")
```

**Maven:**

```xml
<dependency>
  <groupId>io.github.jamsrpay</groupId>
  <artifactId>jamsrpay-java</artifactId>
  <version>0.1.0</version>
</dependency>
```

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
        .pricingCurrency(FiatCurrencyId.USD)
        .paymentTitle("Order #1042")
        .build()
);

Invoice invoice = client.invoices().createForPayment(
    intent.id(),
    new CreateInvoiceForPaymentRequest(AssetId.USDT, NetworkId.TRON_MAINNET)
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
