<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\H5p;

final class ContentTitle
{
    public const MAX_LENGTH = 255;

    public static function encode(string $title): string
    {
        $title = trim(str_replace(["\r", "\n", "\t", "\0"], ' ', $title));

        for ($length = mb_strlen($title); $length >= 0; --$length) {
            $encoded = self::encodeRaw(mb_substr($title, 0, $length));

            if (mb_strlen($encoded) <= self::MAX_LENGTH) {
                return $encoded;
            }
        }

        return '';
    }

    public static function decode(string $title): string
    {
        return html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function encodeRaw(string $title): string
    {
        $encoded = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);

        return str_replace(['{', '}'], ['&#123;', '&#125;'], $encoded);
    }
}
