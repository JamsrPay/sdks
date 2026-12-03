# frozen_string_literal: true

require "json"

module JamsrPay
  class SseParser
    def initialize
      @buffer = +""
    end

    def feed(chunk)
      @buffer << chunk.to_s.dup.force_encoding(Encoding::UTF_8)
      events = []

      while (boundary = find_boundary(@buffer))
        idx, sep_len = boundary
        raw_block = @buffer.byteslice(0, idx)
        @buffer = @buffer.byteslice(idx + sep_len, @buffer.bytesize - idx - sep_len) || +""
        decoded = parse_block(raw_block)
        events << decoded unless decoded.nil?
      end

      events
    end

    def flush
      trailing = @buffer.strip
      @buffer = +""
      return [] if trailing.empty?

      decoded = parse_block(trailing)
      decoded.nil? ? [] : [decoded]
    end

    private

    def find_boundary(buf)
      crlf = buf.index("\r\n\r\n")
      lf = buf.index("\n\n")
      return nil if crlf.nil? && lf.nil?
      return [crlf, 4] if !crlf.nil? && (lf.nil? || crlf < lf)

      [lf, 2]
    end

    def parse_block(block)
      normalized = block.gsub("\r\n", "\n").gsub("\r", "\n")
      event_name = +""
      data_lines = []

      normalized.split("\n", -1).each do |line|
        next if line.empty? || line.start_with?(":")

        colon = line.index(":")
        if colon.nil?
          field = line
          value = ""
        else
          field = line.slice(0, colon)
          value = line.slice(colon + 1, line.length - colon - 1) || ""
          value = value.slice(1, value.length - 1) if value.start_with?(" ")
        end

        if field == "event"
          event_name = value
        elsif field == "data"
          data_lines << value
        end
      end

      return nil if data_lines.empty?

      name = event_name.empty? ? "message" : event_name
      return nil unless name == "invoice.update" || name == "message"

      payload = data_lines.join("\n")
      parsed = JSON.parse(payload)
      raise NetworkError, "Expected JSON object in SSE event frame" unless parsed.is_a?(Hash)

      parsed
    rescue JSON::ParserError => e
      raise NetworkError, "Invalid JSON in SSE event frame: #{e.message}"
    end
  end
end
