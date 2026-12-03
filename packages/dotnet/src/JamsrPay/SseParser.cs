using System.Runtime.CompilerServices;
using System.Text;
using System.Text.Json;

namespace JamsrPay;

internal static class SseParser
{
    public static async IAsyncEnumerable<InvoiceRealtimeEvent> ReadInvoiceEventsAsync(
        HttpResponseMessage response,
        [EnumeratorCancellation] CancellationToken cancellationToken = default)
    {
        await using var stream = await response.Content.ReadAsStreamAsync(cancellationToken).ConfigureAwait(false);
        using var reader = new StreamReader(stream, Encoding.UTF8);

        var eventName = string.Empty;
        var dataLines = new List<string>();

        while (true)
        {
            cancellationToken.ThrowIfCancellationRequested();
            var line = await reader.ReadLineAsync(cancellationToken).ConfigureAwait(false);
            if (line is null)
            {
                if (dataLines.Count > 0)
                {
                    var name = string.IsNullOrEmpty(eventName) ? "message" : eventName;
                    if (name == "invoice.update" || name == "message")
                    {
                        yield return DeserializeEvent(string.Join("\n", dataLines));
                    }
                }
                yield break;
            }

            if (line.Length == 0)
            {
                if (dataLines.Count > 0)
                {
                    var name = string.IsNullOrEmpty(eventName) ? "message" : eventName;
                    eventName = string.Empty;
                    var payload = string.Join("\n", dataLines);
                    dataLines.Clear();
                    if (name == "invoice.update" || name == "message")
                    {
                        yield return DeserializeEvent(payload);
                    }
                }
                else
                {
                    eventName = string.Empty;
                }
                continue;
            }

            if (line.StartsWith(':'))
            {
                continue;
            }

            var colon = line.IndexOf(':');
            var field = colon < 0 ? line : line[..colon];
            var value = colon < 0 ? string.Empty : line[(colon + 1)..];
            if (value.StartsWith(' '))
            {
                value = value[1..];
            }

            if (field == "event")
            {
                eventName = value;
            }
            else if (field == "data")
            {
                dataLines.Add(value);
            }
        }
    }

    private static InvoiceRealtimeEvent DeserializeEvent(string json)
    {
        try
        {
            return JsonSerializer.Deserialize<InvoiceRealtimeEvent>(json, HttpTransport.JsonOptions)
                ?? throw new JamsrPayNetworkException("Null JSON object received in SSE frame.");
        }
        catch (JsonException ex)
        {
            throw new JamsrPayNetworkException($"Invalid JSON payload in SSE frame: {ex.Message}", innerException: ex);
        }
    }
}
