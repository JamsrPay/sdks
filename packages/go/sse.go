package jamsrpay

import (
	"bufio"
	"encoding/json"
	"fmt"
	"io"
	"net/http"
	"strings"
)

// InvoiceEventStream scans Server-Sent Events emitted by `GET /v1/invoices/{id}/events`.
type InvoiceEventStream struct {
	body   io.ReadCloser
	reader *bufio.Reader
	curr   *InvoiceRealtimeEvent
	err    error
	closed bool
}

func newInvoiceEventStream(resp *http.Response) *InvoiceEventStream {
	return &InvoiceEventStream{
		body:   resp.Body,
		reader: bufio.NewReader(resp.Body),
	}
}

// Next advances the stream to the next decoded InvoiceRealtimeEvent.
func (s *InvoiceEventStream) Next() bool {
	if s.closed || s.err != nil {
		return false
	}

	var eventName string
	var dataLines []string

	for {
		line, err := s.reader.ReadString('\n')
		if err != nil && err != io.EOF {
			s.err = &NetworkError{
				Code:      "NETWORK_ERROR",
				Message:   fmt.Sprintf("SSE read error: %v", err),
				IsTimeout: isTimeoutErr(err),
				Cause:     err,
			}
			_ = s.Close()
			return false
		}

		trimmed := strings.TrimRight(line, "\r\n")
		if trimmed == "" {
			if len(dataLines) > 0 {
				name := eventName
				if name == "" {
					name = "message"
				}
				if name == "invoice.update" || name == "message" {
					payload := strings.Join(dataLines, "\n")
					var ev InvoiceRealtimeEvent
					if uerr := json.Unmarshal([]byte(payload), &ev); uerr != nil {
						s.err = &NetworkError{
							Code:    "NETWORK_ERROR",
							Message: fmt.Sprintf("invalid JSON in SSE frame: %v", uerr),
							Cause:   uerr,
						}
						_ = s.Close()
						return false
					}
					s.curr = &ev
					return true
				}
				eventName = ""
				dataLines = nil
			}
			if err == io.EOF {
				_ = s.Close()
				return false
			}
			continue
		}

		if !strings.HasPrefix(trimmed, ":") {
			field := trimmed
			value := ""
			if idx := strings.IndexByte(trimmed, ':'); idx >= 0 {
				field = trimmed[:idx]
				value = trimmed[idx+1:]
				if strings.HasPrefix(value, " ") {
					value = value[1:]
				}
			}
			switch field {
			case "event":
				eventName = value
			case "data":
				dataLines = append(dataLines, value)
			}
		}

		if err == io.EOF {
			if len(dataLines) > 0 {
				name := eventName
				if name == "" {
					name = "message"
				}
				if name == "invoice.update" || name == "message" {
					payload := strings.Join(dataLines, "\n")
					var ev InvoiceRealtimeEvent
					if uerr := json.Unmarshal([]byte(payload), &ev); uerr != nil {
						s.err = &NetworkError{
							Code:    "NETWORK_ERROR",
							Message: fmt.Sprintf("invalid JSON in SSE frame: %v", uerr),
							Cause:   uerr,
						}
						_ = s.Close()
						return false
					}
					s.curr = &ev
					_ = s.Close()
					return true
				}
			}
			_ = s.Close()
			return false
		}
	}
}

// Event returns the most recently scanned InvoiceRealtimeEvent.
func (s *InvoiceEventStream) Event() *InvoiceRealtimeEvent {
	return s.curr
}

// Err returns any non-EOF error encountered while streaming.
func (s *InvoiceEventStream) Err() error {
	return s.err
}

// Close closes the underlying HTTP response stream.
func (s *InvoiceEventStream) Close() error {
	if s.closed {
		return nil
	}
	s.closed = true
	if s.body != nil {
		return s.body.Close()
	}
	return nil
}
