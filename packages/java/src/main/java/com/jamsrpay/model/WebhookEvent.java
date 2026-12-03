package com.jamsrpay.model;

import java.util.Map;

public record WebhookEvent(String type, Map<String, Object> data) {}
