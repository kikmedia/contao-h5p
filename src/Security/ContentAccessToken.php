<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Security;

use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

final class ContentAccessToken
{
    private const PUBLIC = '0';

    private const RESTRICTED = '1';

    private const RESTRICTED_OFFLINE = '2';

    public function __construct(
        private readonly string $secret,
        private readonly int $embedUrlTtl,
    ) {
    }

    public function cookie(int $contentId, string $path, bool $restricted = false, bool $offline = false): Cookie
    {
        $status = match (true) {
            !$restricted => self::PUBLIC,
            $offline => self::RESTRICTED_OFFLINE,
            default => self::RESTRICTED,
        };
        $expires = time() + ($restricted ? min($this->embedUrlTtl, EmbedUrlSigner::RESTRICTED_MAX_TTL) : $this->embedUrlTtl);

        return Cookie::create(self::name($contentId))
            ->withValue($expires.'.'.$status.'.'.$this->hash($contentId, $expires, $status))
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
        $status = $this->status($request, $contentId);

        return null !== $status && (self::PUBLIC !== $status || $isPublic);
    }

    /**
     * Ob ein geschützter Inhalt im Browser gespeichert werden darf.
     */
    public function allowsOffline(Request $request, int $contentId): bool
    {
        return self::RESTRICTED_OFFLINE === $this->status($request, $contentId);
    }

    /**
     * Ob das Cookie fehlt oder nur die Frist vorbei ist. Abgelaufene Cookies schickt der Browser nicht mehr mit.
     */
    public function isExpired(Request $request, int $contentId): bool
    {
        return !$request->cookies->has(self::name($contentId)) || null !== $this->status($request, $contentId, true) && null === $this->status($request, $contentId);
    }

    private function status(Request $request, int $contentId, bool $ignoreExpiry = false): string|null
    {
        $value = $request->cookies->getString(self::name($contentId));

        if (1 !== preg_match('/^(\d{1,12})\.([012])\.([a-f0-9]{64})$/D', $value, $matches)) {
            return null;
        }

        $expires = (int) $matches[1];

        if ((!$ignoreExpiry && $expires < time()) || !hash_equals($this->hash($contentId, $expires, $matches[2]), $matches[3])) {
            return null;
        }

        return $matches[2];
    }

    private static function name(int $contentId): string
    {
        return 'h5p_access_'.$contentId;
    }

    private function hash(int $contentId, int $expires, string $status): string
    {
        return hash_hmac('sha256', 'contao_h5p_content|'.$contentId.'|'.$expires.'|'.$status, $this->secret);
    }
}
