package com.jamsrpay.errors;

import com.jamsrpay.internal.Json;
import java.time.ZonedDateTime;
import java.time.format.DateTimeFormatter;
import java.util.List;
import java.util.Map;

public final class ApiException extends JamsrPayException {
    private static final long serialVersionUID = 1L;
    private final int httpStatus;
    private final String title;
    private final String detail;
    private final String type;
    private final String field;
    private final String requestId;
    private final boolean retryable;
    private final Integer retryAfterSeconds;
    private final String rawBody;

    public ApiException(
            String message,
            int httpStatus,
            String code,
            String title,
            String detail,
            String type,
            String field,
            String requestId,
            boolean retryable,
            Integer retryAfterSeconds,
            String rawBody
    ) {
        super(message, code);
        this.httpStatus = httpStatus;
        this.title = title;
        this.detail = detail;
        this.type = type;
        this.field = field;
        this.requestId = requestId;
        this.retryable = retryable;
        this.retryAfterSeconds = retryAfterSeconds;
        this.rawBody = rawBody;
    }

    public int getHttpStatus() { return httpStatus; }
    public String getTitle() { return title; }
    public String getDetail() { return detail; }
    public String getType() { return type; }
    public String getField() { return field; }
    public String getRequestId() { return requestId; }
    public boolean isRetryable() { return retryable; }
    public Integer getRetryAfterSeconds() { return retryAfterSeconds; }
    public String getRawBody() { return rawBody; }

    public static boolean isRetryableStatus(int status) {
        return status == 409 || status == 429 || status >= 500;
    }

    public static Integer parseRetryAfterSeconds(String header) {
        if (header == null || header.isBlank()) {
            return null;
        }
        String trimmed = header.trim();
        if (trimmed.chars().allMatch(Character::isDigit)) {
            try {
                return Integer.parseInt(trimmed);
            } catch (NumberFormatException ignored) {
                return null;
            }
        }
        try {
            ZonedDateTime dt = ZonedDateTime.parse(trimmed, DateTimeFormatter.RFC_1123_DATE_TIME);
            long secs = Math.max(0, dt.toEpochSecond() - (System.currentTimeMillis() / 1000L));
            return (int) Math.min(Integer.MAX_VALUE, secs);
        } catch (Exception ignored) {
            return null;
        }
    }

    public static ApiException fromResponse(int httpStatus, Map<String, List<String>> headers, String rawBody) {
        String headerReqId = nonEmpty(headerCI(headers, "x-request-id"));
        Integer retryAfter = parseRetryAfterSeconds(headerCI(headers, "retry-after"));

        if (rawBody != null && !rawBody.isBlank()) {
            try {
                Object parsed = Json.parse(rawBody);
                if (parsed instanceof Map<?, ?> rawMap) {
                    @SuppressWarnings("unchecked")
                    Map<String, Object> body = (Map<String, Object>) rawMap;
                    int status = body.get("status") instanceof Number n ? n.intValue() : httpStatus;
                    String code = nonEmpty(asStr(body.get("code")));
                    if (code == null) {
                        code = "HTTP_" + status;
                    }
                    String title = nonEmpty(asStr(body.get("title")));
                    String detail = nonEmpty(asStr(body.get("detail")));
                    String bodyMsg = nonEmpty(asStr(body.get("message")));
                    String type = nonEmpty(asStr(body.get("type")));
                    String field = nonEmpty(asStr(body.get("field")));
                    String reqId = nonEmpty(asStr(body.get("request_id")));
                    if (reqId == null) {
                        reqId = headerReqId;
                    }

                    String message = detail != null ? detail : (bodyMsg != null ? bodyMsg : (title != null ? title : "JamsrPay API error (" + status + ")"));
                    return new ApiException(
                            message,
                            status,
                            code,
                            title,
                            detail,
                            type,
                            field,
                            reqId,
                            isRetryableStatus(status),
                            retryAfter,
                            rawBody
                    );
                }
            } catch (Exception ignored) {
                // Fall back to text body.
            }
        }

        String text = nonEmpty(rawBody);
        return new ApiException(
                text != null ? text : "JamsrPay API error (" + httpStatus + ")",
                httpStatus,
                "HTTP_" + httpStatus,
                null,
                null,
                null,
                null,
                headerReqId,
                isRetryableStatus(httpStatus),
                retryAfter,
                rawBody
        );
    }

    private static String headerCI(Map<String, List<String>> headers, String target) {
        if (headers == null) {
            return null;
        }
        for (Map.Entry<String, List<String>> entry : headers.entrySet()) {
            if (entry.getKey() != null && entry.getKey().equalsIgnoreCase(target)) {
                List<String> vals = entry.getValue();
                if (vals != null && !vals.isEmpty()) {
                    return vals.get(0);
                }
            }
        }
        return null;
    }

    private static String asStr(Object obj) {
        return obj instanceof String s ? s : null;
    }

    private static String nonEmpty(String s) {
        return s == null || s.isBlank() ? null : s;
    }
}
