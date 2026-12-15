<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 16 Sep 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Services\Gmail;

use Illuminate\Support\Arr;

class GmailMessageParser
{
    public static function threadId(array $raw): string
    {
        return (string) Arr::get($raw, 'threadId');
    }

    public static function header(array $raw, string $name): ?string
    {
        $headers = Arr::get($raw, 'payload.headers', []);

        foreach ($headers as $header) {
            if (strcasecmp(Arr::get($header, 'name', ''), $name) === 0) {
                return Arr::get($header, 'value');
            }
        }

        return null;
    }

    /**
     * @return array{name: ?string, address: ?string}
     */
    public static function fromAddress(array $raw): array
    {
        $from = self::header($raw, 'From');

        if (! $from) {
            return ['name' => null, 'address' => null];
        }

        return self::parseAddress($from);
    }

    /**
     * Everyone a header names. A comma inside a quoted name ("Doe, Jane" <jane@x.com>) is part
     * of the name, not a separator.
     *
     * @return array<int, array{name: ?string, address: string}>
     */
    public static function addresses(array $raw, string $header): array
    {
        $value = self::header($raw, $header);

        if (! $value) {
            return [];
        }

        $addresses = [];

        foreach (preg_split('/,(?=(?:[^"]*"[^"]*")*[^"]*$)/', $value) as $part) {
            $address = self::parseAddress($part);

            if ($address['address'] && filter_var($address['address'], FILTER_VALIDATE_EMAIL)) {
                $addresses[] = $address;
            }
        }

        return $addresses;
    }

    /**
     * @return array{name: ?string, address: ?string}
     */
    private static function parseAddress(string $value): array
    {
        if (preg_match('/^(.*?)<(.+?)>$/', trim($value), $matches)) {
            $name = trim($matches[1], " \t\"'");

            return ['name' => $name !== '' ? $name : null, 'address' => trim($matches[2])];
        }

        $address = trim($value);

        return ['name' => null, 'address' => $address !== '' ? $address : null];
    }

    public static function body(array $raw): string
    {
        $payload = Arr::get($raw, 'payload', []);

        $plain = self::findPart($payload, 'text/plain');
        if ($plain !== null) {
            $text = self::trimQuotedHistory(self::decodeText($plain));

            if (!self::isBlank($text)) {
                return $text;
            }
        }

        $html = self::findPart($payload, 'text/html');
        if ($html !== null) {
            return self::trimQuotedHistory(self::htmlToText(self::decodeText($html)));
        }

        return '';
    }

    /**
     * Some clients (Libero Mail) send an empty or whitespace-only plain part beside the html
     * one that holds what the customer wrote.
     */
    private static function isBlank(string $text): bool
    {
        return trim(str_replace("\xc2\xa0", ' ', $text)) === '';
    }

    /**
     * The message as it was designed, for showing. Null when the sender only wrote plain text,
     * which is most real correspondence: there is nothing to render and the text is the message.
     */
    public static function htmlBody(array $raw): ?string
    {
        $html = self::findPart(Arr::get($raw, 'payload', []), 'text/html');

        return $html !== null ? self::decodeText($html) : null;
    }

    /**
     * strip_tags removes the tags but keeps what is between them, so a stylesheet in the head
     * survived as text and the message read "*{box-sizing:border-box}body{margin:0...". Those
     * blocks go whole, before anything else is stripped.
     */
    private static function htmlToText(string $html): string
    {
        $html = preg_replace('/<(style|script|head|title)\b[^>]*>.*?<\/\1>|<!--.*?-->/is', ' ', $html) ?? $html;

        // A reply sent without a plain text part quotes the earlier mail in a blockquote. When the
        // quote ends the mail its lines get the ">" a plain text reply has, so trimQuotedHistory
        // decides the same way for both. Anything written after the quote (Thunderbird and Apple
        // Mail reply below it, or between quotes) is the customer's, so then nothing is marked.
        if (preg_match('/<blockquote\b[^>]*(class="[^"]*gmail_quote|type="?cite)/i', $html, $match, PREG_OFFSET_CAPTURE)) {
            $quote = substr($html, $match[0][1]);

            if (self::markupToText(substr($quote, (int) strripos($quote, '</blockquote>'))) === '') {
                return trim(self::markupToText(substr($html, 0, $match[0][1]))."\n".preg_replace('/^/m', '> ', self::markupToText($quote)));
            }
        }

        return self::markupToText($html);
    }

    private static function markupToText(string $html): string
    {
        $html = str_ireplace(['<br>', '<br/>', '<br />', '</p>', '</div>', '</tr>'], "\n", $html);

        // Decode before stripping, and do both twice: "&lt;script&gt;" survives a strip
        // untouched, so decoding afterwards would write a real tag into the stored message.
        $text = $html;

        for ($pass = 0; $pass < 2; $pass++) {
            $text = preg_replace('/<(style|script|head|title)\b[^>]*>.*?<\/\1>/is', ' ', $text) ?? $text;
            $text = preg_replace('/<!--.*?-->/s', ' ', $text) ?? $text;
            $text = stripTagsKeepingEmailAddresses(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        // Layout markup leaves runs of blank lines and non breaking spaces behind it.
        $text = str_replace("\xc2\xa0", ' ', $text);
        $text = preg_replace('/[ \t]+/', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;

        return trim($text);
    }

    /**
     * Inline parts are reported too, marked as such: they are the pictures inside an email, and
     * with the markup discarded they are the only way to see what was sent. The caller decides
     * what to do with them, because most are signature logos and spacers.
     *
     * @return array<int, array{filename: string, mimeType: string, attachmentId: ?string, data: ?string, inline: bool, contentId: ?string, size: int}>
     */
    public static function attachments(array $part): array
    {
        $attachments = [];
        $filename    = (string) Arr::get($part, 'filename', '');
        $inline      = self::isInline($part);
        $mimeType    = (string) Arr::get($part, 'mimeType', 'application/octet-stream');

        if ($filename !== '' || ($inline && str_starts_with($mimeType, 'image/'))) {
            $attachments[] = [
                'filename'     => $filename !== '' ? $filename : 'image',
                'mimeType'     => $mimeType,
                'attachmentId' => Arr::get($part, 'body.attachmentId'),
                'data'         => Arr::get($part, 'body.data'),
                'inline'       => $inline,
                'contentId'    => self::contentId($part),
                'size'         => (int) Arr::get($part, 'body.size', 0),
            ];
        }

        foreach (Arr::get($part, 'parts', []) as $child) {
            array_push($attachments, ...self::attachments($child));
        }

        return $attachments;
    }

    /**
     * Photographs too large to attach are sent as Drive links, and Gmail writes them into the
     * text as "[image: Image]" with a filename and nothing behind it. The links are only in the
     * markup, so that is where they are read from.
     *
     * @return array<int, string>
     */
    public static function driveFileIds(?string $html): array
    {
        if (! $html) {
            return [];
        }

        preg_match_all('#drive\.google\.com/(?:file/d/|open\?id=|uc\?(?:[^"\'<>]*&)?id=)([A-Za-z0-9_-]{10,})#i', $html, $matches);

        return array_values(array_unique($matches[1]));
    }

    public static function decodeData(string $base64url): string
    {
        return self::decode($base64url);
    }

    /**
     * What the markup points at with src="cid:...". The header carries it in angle brackets,
     * the markup never does.
     */
    private static function contentId(array $part): ?string
    {
        $contentId = self::header(['payload' => $part], 'Content-ID');

        if ($contentId === null) {
            return null;
        }

        return trim(trim($contentId), '<>') ?: null;
    }

    private static function isInline(array $part): bool
    {
        $disposition = self::header(['payload' => $part], 'Content-Disposition');

        return $disposition !== null && str_starts_with(strtolower(trim($disposition)), 'inline');
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function findPart(array $part, string $mimeType): ?array
    {
        if (Arr::get($part, 'mimeType') === $mimeType) {
            return Arr::get($part, 'body.data') ? $part : null;
        }

        foreach (Arr::get($part, 'parts', []) as $child) {
            $found = self::findPart($child, $mimeType);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    private static function decode(string $base64url): string
    {
        return (string) base64_decode(str_replace(['-', '_'], ['+', '/'], $base64url));
    }

    /**
     * @param  array<string, mixed>  $part
     */
    private static function decodeText(array $part): string
    {
        return self::toUtf8(
            self::decode((string) Arr::get($part, 'body.data')),
            self::charset($part)
        );
    }

    /**
     * @param  array<string, mixed>  $part
     */
    private static function charset(array $part): ?string
    {
        $contentType = (string) self::header(['payload' => $part], 'Content-Type');

        return preg_match('/charset\s*=\s*"?([A-Za-z0-9_\-]+)"?/i', $contentType, $matches) ? $matches[1] : null;
    }

    /**
     * Mail does not have to be UTF-8, and does not always say honestly what it is. Stored as it
     * arrived, a Latin body is bytes Postgres refuses outright, and the whole message was lost
     * with it: the job failed, nothing was written and nothing labelled it, so it stayed unread
     * in the inbox with no sign it had ever been offered to Aiku.
     *
     * Senders mislabel UTF-8: Outlook sent Spanish mail marked iso-8859-1 whose bytes were UTF-8,
     * and converting it again turned "Fátima" into "FÃ¡tima". Valid UTF-8 is therefore kept as it
     * is and the declared charset only decides bytes that are not UTF-8. The 7-bit encodings
     * (ISO-2022-JP, UTF-7, HZ) are plain ASCII bytes and always look like valid UTF-8, so they
     * are always converted from what they declare.
     */
    private static function toUtf8(string $text, ?string $charset): string
    {
        if (mb_check_encoding($text, 'UTF-8') && ! self::isSevenBitCharset($charset)) {
            return $text;
        }

        if ($charset !== null && ! in_array(strtolower($charset), ['utf-8', 'utf8', 'us-ascii', 'ascii'], true)) {
            try {
                $converted = mb_convert_encoding($text, 'UTF-8', $charset);

                if (mb_check_encoding($converted, 'UTF-8')) {
                    return $converted;
                }
            } catch (\ValueError) {
                // An encoding name we do not know is no better than none: fall through.
            }
        }

        // Last resort for a body that lied about its charset or arrived damaged: readable and
        // stored beats correct and discarded, and Windows-1252 maps every byte to something.
        return mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
    }

    private static function isSevenBitCharset(?string $charset): bool
    {
        return $charset !== null && preg_match('/^(iso-2022|utf-7|hz-gb)/i', $charset) === 1;
    }

    /**
     * When unsure, the text stays: a quote left in costs a few lines to scroll past, while text
     * cut away is what the customer wrote and nobody reads it.
     */
    private static function trimQuotedHistory(string $body): string
    {
        // Split on real line endings only. \R also matches the single byte 0x85, which is the
        // continuation byte of many ordinary letters: it cut Polish "a with ogonek" and calendar
        // emoji in half, replaced the second byte with a newline, and what came out was no longer
        // valid UTF-8, so the database refused the whole message and the mail was lost.
        $lines = preg_split('/\r\n|\n|\r/', $body);
        $cut   = count($lines);

        foreach ($lines as $index => $line) {
            if (preg_match('/^On .+wrote:$/', trim($line))) {
                $cut = self::endsInQuote($lines, $index + 1) ? $index : $cut;
                break;
            }
            if (str_starts_with(trim($line), '>')) {
                $cut = self::endsInQuote($lines, $index) ? self::quoteCut($lines, $index) : $cut;
                break;
            }
        }

        return trim(implode("\n", array_slice($lines, 0, $cut))) ?: trim($body);
    }

    /**
     * A reply written below the quote or between quotes (Thunderbird, Apple Mail, Gmail's quote
     * selected text) has the customer's text after it, and cutting at the quote threw it away.
     */
    private static function endsInQuote(array $lines, int $from): bool
    {
        foreach (array_slice($lines, $from) as $line) {
            if (trim($line) !== '' && !str_starts_with(trim($line), '>')) {
                return false;
            }
        }

        return true;
    }

    /**
     * The "… wrote:" line above a quoted block is in the sender's mail client language
     * ("29 Eki 2026 Per 13:20 tarihinde Lavera şunu yazdı:"), Gmail wraps it over up to three
     * lines and Gmail mobile puts it straight under the signature, so it is recognised by shape:
     * the fewest lines right above the quote that end in a colon and carry a time and a date or
     * an address. Left in, it outweighed a short reply and the conversation was taken to be
     * Turkish. A line ending in ":" without that shape ("Begin forwarded message:", "Here is my
     * order number:") introduces what is quoted, so the quote stays with it.
     */
    private static function quoteCut(array $lines, int $quoteIndex): int
    {
        $end = $quoteIndex;
        while ($end > 0 && trim($lines[$end - 1]) === '') {
            $end--;
        }

        if ($end === 0 || !preg_match('/[:：]$/u', trim($lines[$end - 1]))) {
            return $quoteIndex;
        }

        // ponytail: shape match can still take a customer line like "Price 14.50 in 2025, now:"; it never empties the body
        for ($start = $end - 1; $start >= max(1, $end - 3) && trim($lines[$start]) !== ''; $start--) {
            if (self::looksLikeQuoteHeader(implode(' ', array_slice($lines, $start, $end - $start)))) {
                return $start;
            }
        }

        return count($lines);
    }

    private static function looksLikeQuoteHeader(string $text): bool
    {
        $hasTime         = preg_match('/(?<!\d)\d{1,2}[:.]\d{2}(?!\d)/u', $text) === 1;
        $hasDateOrSender = preg_match('/(?<!\d)(19|20)\d{2}(?!\d)|(?<!\d)\d{1,2}[.\/-]\d{1,2}[.\/-]\d{2}|@/u', $text) === 1;

        return $hasTime && $hasDateOrSender;
    }
}
