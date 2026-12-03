use reqwest::Response;

use crate::{errors::JamsrPayError, types::InvoiceRealtimeEvent};

/// Async Server-Sent Events reader returned by `client.invoices().stream_events(...)`.
pub struct InvoiceEventStream {
    response: Response,
    buffer: Vec<u8>,
    eof: bool,
}

impl InvoiceEventStream {
    pub(crate) fn new(response: Response) -> Self {
        Self {
            response,
            buffer: Vec::new(),
            eof: false,
        }
    }

    /// Reads the next `InvoiceRealtimeEvent` from the stream, returning `Ok(None)` cleanly on EOF.
    pub async fn next(&mut self) -> Result<Option<InvoiceRealtimeEvent>, JamsrPayError> {
        loop {
            if let Some((idx, sep_len)) = find_event_boundary(&self.buffer) {
                let block_bytes = self.buffer[..idx].to_vec();
                self.buffer.drain(..idx + sep_len);
                if let Some(ev) = decode_block(&block_bytes)? {
                    return Ok(Some(ev));
                }
                continue;
            }

            if self.eof {
                if !self.buffer.is_empty() {
                    let trailing = std::mem::take(&mut self.buffer);
                    if let Some(ev) = decode_block(&trailing)? {
                        return Ok(Some(ev));
                    }
                }
                return Ok(None);
            }

            match self.response.chunk().await {
                Ok(Some(chunk)) => self.buffer.extend_from_slice(&chunk),
                Ok(None) => self.eof = true,
                Err(err) => {
                    return Err(JamsrPayError::Network {
                        message: format!("SSE stream read failed: {err}"),
                        is_timeout: err.is_timeout(),
                    });
                }
            }
        }
    }
}

fn find_event_boundary(buf: &[u8]) -> Option<(usize, usize)> {
    for i in 0..buf.len() {
        if i + 1 < buf.len() && buf[i] == b'\n' && buf[i + 1] == b'\n' {
            return Some((i, 2));
        }
        if i + 3 < buf.len()
            && buf[i] == b'\r'
            && buf[i + 1] == b'\n'
            && buf[i + 2] == b'\r'
            && buf[i + 3] == b'\n'
        {
            return Some((i, 4));
        }
    }
    None
}

fn decode_block(block: &[u8]) -> Result<Option<InvoiceRealtimeEvent>, JamsrPayError> {
    let text = String::from_utf8(block.to_vec()).map_err(|e| JamsrPayError::Network {
        message: format!("invalid UTF-8 sequence in SSE stream: {e}"),
        is_timeout: false,
    })?;
    let normalized = text.replace("\r\n", "\n").replace('\r', "\n");

    let mut event_name = String::new();
    let mut data_lines: Vec<String> = Vec::new();

    for line in normalized.lines() {
        if line.is_empty() || line.starts_with(':') {
            continue;
        }
        let (field, mut value) = match line.split_once(':') {
            Some((f, v)) => (f, v),
            None => (line, ""),
        };
        if let Some(stripped) = value.strip_prefix(' ') {
            value = stripped;
        }
        match field {
            "event" => event_name = value.to_owned(),
            "data" => data_lines.push(value.to_owned()),
            _ => {}
        }
    }

    if data_lines.is_empty() {
        return Ok(None);
    }

    let name = if event_name.is_empty() {
        "message"
    } else {
        event_name.as_str()
    };
    if name != "invoice.update" && name != "message" {
        return Ok(None);
    }

    let payload = data_lines.join("\n");
    let event = serde_json::from_str::<InvoiceRealtimeEvent>(&payload).map_err(|e| {
        JamsrPayError::Network {
            message: format!("invalid JSON payload in SSE frame: {e}"),
            is_timeout: false,
        }
    })?;
    Ok(Some(event))
}
