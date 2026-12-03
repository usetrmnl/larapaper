<?php

namespace App\Services\Plugin\Parsers;

use DOMDocument;
use DOMElement;
use DOMText;
use Exception;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use ValueError;

/**
 * Converts XML responses the way TRMNL does (Rails `Hash.from_xml` with the REXML backend):
 * element names lose their namespace prefix, attributes become keys, text (CDATA included)
 * becomes the value, repeated elements become lists, empty elements become null and dashes
 * in keys become underscores.
 */
class XmlResponseParser implements ResponseParser
{
    private const string CONTENT_KEY = '__content__';

    private const int MAX_DEPTH = 100;

    public function parse(Response $response): ?array
    {
        $contentType = $response->header('Content-Type');

        if (! $contentType || ! str_contains(mb_strtolower($contentType), 'xml')) {
            return null;
        }

        try {
            $root = $this->loadRootElement($response->body());

            return [$this->normalizeKey($root->localName) => $this->normalize($this->collapse($root, self::MAX_DEPTH))];
        } catch (Exception|ValueError $exception) {
            Log::warning('Failed to parse XML response: '.$exception->getMessage());

            return ['error' => 'Failed to parse XML response'];
        }
    }

    private function loadRootElement(string $xml): DOMElement
    {
        $previousUseErrors = libxml_use_internal_errors(true);

        try {
            $document = new DOMDocument();
            $loaded = $document->loadXML($xml, LIBXML_NONET | LIBXML_NOCDATA);
            $error = libxml_get_last_error();
            libxml_clear_errors();
        } finally {
            libxml_use_internal_errors($previousUseErrors);
        }

        if (! $loaded || ! $document->documentElement instanceof DOMElement) {
            throw new RuntimeException('Invalid XML content'.($error ? ': '.mb_trim($error->message) : ''));
        }

        return $document->documentElement;
    }

    /**
     * Mirrors ActiveSupport's XmlMini_REXML#collapse: attributes, then child elements, then text.
     *
     * @return array<string, mixed>
     */
    private function collapse(DOMElement $element, int $depth): array
    {
        if ($depth === 0) {
            throw new RuntimeException('Document too deep');
        }

        $hash = [];

        foreach ($element->attributes ?? [] as $attribute) {
            $hash[$attribute->nodeName] = $attribute->nodeValue;
        }

        $hasChildElements = false;
        $hasText = false;
        $text = '';

        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $hasChildElements = true;
                $this->merge($hash, $child->localName, $this->collapse($child, $depth - 1));
            } elseif ($child instanceof DOMText) {
                $hasText = true;
                $text .= $child->data;
            }
        }

        if ($hasChildElements ? mb_trim($text) !== '' : $hasText) {
            $this->merge($hash, self::CONTENT_KEY, $text);
        }

        return $hash;
    }

    /**
     * Mirrors XmlMini's merge!: a repeated key turns into a list.
     *
     * @param  array<string, mixed>  $hash
     */
    private function merge(array &$hash, string $key, mixed $value): void
    {
        if (! array_key_exists($key, $hash)) {
            $hash[$key] = $value;

            return;
        }

        if ($this->isList($hash[$key])) {
            $hash[$key][] = $value;

            return;
        }

        $hash[$key] = [$hash[$key], $value];
    }

    /**
     * Mirrors ActiveSupport::XMLConverter#deep_to_h.
     */
    private function normalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if ($this->isList($value)) {
            $items = array_map($this->normalize(...), $value);

            return count($items) > 1 ? $items : $items[0];
        }

        return $this->normalizeHash($value);
    }

    /**
     * Mirrors ActiveSupport::XMLConverter#process_hash.
     *
     * @param  array<string, mixed>  $hash
     */
    private function normalizeHash(array $hash): mixed
    {
        $normalizedHash = [];
        foreach ($hash as $key => $value) {
            $normalizedHash[$this->normalizeKey((string) $key)] = $value;
        }
        $hash = $normalizedHash;

        $type = $hash['type'] ?? null;
        $content = $hash[self::CONTENT_KEY] ?? null;

        if ($type === 'array') {
            return $this->normalizeTypedArray($hash);
        }

        if (is_string($content) && (count($hash) === 1 || mb_trim($content) !== '')) {
            return $this->castContent($content, is_string($type) ? $type : null);
        }

        if ($type === 'string' && ($hash['nil'] ?? null) !== 'true') {
            return '';
        }

        $isNothing = $hash === [] || ($hash['nil'] ?? null) === 'true';
        $isGarbage = is_string($type) && count($hash) === 1;

        if ($isNothing || $isGarbage) {
            return null;
        }

        return array_map($this->normalize(...), $hash);
    }

    /**
     * Elements with type="array" become a list of their first child element's entries.
     *
     * @param  array<string, mixed>  $hash
     * @return array<int, mixed>
     */
    private function normalizeTypedArray(array $hash): array
    {
        $entries = null;
        foreach ($hash as $value) {
            if (! is_string($value)) {
                $entries = $value;
                break;
            }
        }

        if ($entries === null || ($hash[self::CONTENT_KEY] ?? null) === '') {
            return [];
        }

        if ($this->isList($entries)) {
            return array_map($this->normalize(...), $entries);
        }

        return [$this->normalize($entries)];
    }

    /**
     * Applies the typecasts of ActiveSupport::XmlMini::PARSING that map onto JSON values.
     */
    private function castContent(string $content, ?string $type): mixed
    {
        return match ($type) {
            'integer' => (int) $content,
            'float', 'decimal' => (float) $content,
            'boolean' => in_array(mb_trim($content), ['1', 'true'], true),
            default => $content,
        };
    }

    private function normalizeKey(string $key): string
    {
        return str_replace('-', '_', $key);
    }

    /**
     * Collapsed hashes always have string keys and repeated elements hold at least two entries,
     * so a non-empty list is a repeated element and an empty array is an empty element.
     */
    private function isList(mixed $value): bool
    {
        return is_array($value) && $value !== [] && array_is_list($value);
    }
}
