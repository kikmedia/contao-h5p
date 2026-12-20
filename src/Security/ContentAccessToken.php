<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Security;

use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

final class ContentAccessToken
{
    public function __construct(
        private readonly string $secret,
        private readonly int $embedUrlTtl,
    ) {
    }

    public function cookie(int $contentId, string $path, bool $restricted = false): Cookie
    {
        $expires = time() + ($restricted ? min($this->embedUrlTtl, EmbedUrlSigner::RESTRICTED_MAX_TTL) : $this->embedUrlTtl);

        return Cookie::create(self::name($contentId))
            ->withValue($expires.'.'.($restricted ? '1' : '0').'.'.$this->hash($contentId, $expires, $restricted))
            ->withExpires($expires)
            ->withPath($path)
            ->withSecure(true)
            ->withHttpOnly(true)
            ->withSameSite(Cookie::SAMESITE_LAX)
        ;
    }

    /**
     * @param bool $isPublic ob der Inhalt gerade in einem sichtbaren, ungeschützten Element steckt
     */
    public function isValid(Request $request, int $contentId, bool $isPublic): bool
    {
        $value = $request->cookies->getString(self::name($contentId));

        if (1 !== preg_match('/^(\d{1,12})\.([01])\.([a-f0-9]{64})$/', $value, $matches)) {
            return false;
        }

        $expires = (int) $matches[1];
        $restricted = '1' === $matches[2];

        if ($expires < time()) {
            return false;
        }

        if (!hash_equals($this->hash($contentId, $expires, $restricted), $matches[3])) {
            return false;
        }

        return $restricted || $isPublic;
    }

    private static function name(int $contentId): string
    {
        return 'h5p_access_'.$contentId;
    }

    private function hash(int $contentId, int $expires, bool $restricted): string
    {
        return hash_hmac('sha256', 'contao_h5p_content|'.$contentId.'|'.$expires.'|'.($restricted ? '1' : '0'), $this->secret);
    }
}
