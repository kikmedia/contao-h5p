<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Security;

use Kikmedia\ContaoH5pBundle\H5p\H5pUrls;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;

final class EmbedUrlSigner
{
    private const RESTRICTED_PARAMETER = 'r';

    private const EXPIRATION_PARAMETER = '_expiration';

    public const RESTRICTED_MAX_TTL = 3600;

    public function __construct(
        private readonly UriSigner $uriSigner,
        private readonly H5pUrls $urls,
        private readonly int $embedUrlTtl,
    ) {
    }

    public function embedUrl(int $elementId, bool $restricted): string
    {
        return $this->sign('contao_h5p_embed', $elementId, $restricted);
    }

    public function manifestUrl(int $elementId, bool $restricted): string
    {
        return $this->sign('contao_h5p_manifest', $elementId, $restricted);
    }

    public function isValid(Request $request): bool
    {
        return $request->query->has(self::EXPIRATION_PARAMETER) && $this->uriSigner->checkRequest($request);
    }

    public function isRestricted(Request $request): bool
    {
        return '1' === $request->query->get(self::RESTRICTED_PARAMETER);
    }

    public function ttl(bool $restricted = false): int
    {
        return $restricted ? min($this->embedUrlTtl, self::RESTRICTED_MAX_TTL) : $this->embedUrlTtl;
    }

    private function sign(string $route, int $elementId, bool $restricted): string
    {
        $url = $this->urls->route($route, ['element' => $elementId, self::RESTRICTED_PARAMETER => $restricted ? 1 : 0]);

        return $this->uriSigner->sign($url, new \DateTimeImmutable('+'.$this->ttl($restricted).' seconds'));
    }
}
