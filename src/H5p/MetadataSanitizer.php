<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\H5p;

final class MetadataSanitizer
{
    /**
     * @param array<string, mixed>|object $metadata
     * @return array<string, mixed>
     */
    public static function sanitize(array|object $metadata): array
    {
        $metadata = (array) $metadata;

        if (\array_key_exists('source', $metadata) && !self::isHttpUrl($metadata['source'])) {
            unset($metadata['source']);
        }

        return $metadata;
    }

    public static function isHttpUrl(mixed $value): bool
    {
        if (!\is_string($value) || '' === $value || \strlen($value) > 2048) {
            return false;
        }

        $decoded = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if (1 === preg_match('/[\x00-\x20\x7F]/', $decoded)) {
            return false;
        }

        $scheme = strtolower((string) parse_url($decoded, PHP_URL_SCHEME));
        $host = (string) parse_url($decoded, PHP_URL_HOST);

        return \in_array($scheme, ['http', 'https'], true) && '' !== $host;
    }
}
