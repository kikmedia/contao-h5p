<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Security;

use Kikmedia\ContaoH5pBundle\H5p\H5pUrls;
use Symfony\Component\HttpFoundation\Exception\ExpiredSignedUriException;
use Symfony\Component\HttpFoundation\Exception\SignedUriException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;

final class EmbedUrlSigner
{
    private const RESTRICTED_PARAMETER = 'r';

    private const OFFLINE_PARAMETER = 'o';

    private const CLEAR_TTL = 300;

    private const EXPIRATION_PARAMETER = '_expiration';

    public const RESTRICTED_MAX_TTL = 3600;

    public function __construct(
        private readonly UriSigner $uriSigner,
        private readonly H5pUrls $urls,
        private readonly int $embedUrlTtl,
    ) {
    }

    /**
     * @param bool $offline ob ein geschützter Inhalt im Browser gespeichert werden darf; öffentliche dürfen es immer
     */
    public function embedUrl(int $elementId, bool $restricted, bool $offline = false): string
    {
        return $this->sign('contao_h5p_embed', $elementId, $restricted, $offline);
    }

    public function manifestUrl(int $elementId, bool $restricted, bool $offline = false): string
    {
        return $this->sign('contao_h5p_manifest', $elementId, $restricted, $offline);
    }

    /**
     * Seite, die alle gespeicherten Inhalte im Browser löscht. In einem iframe laden.
     */
    public function clearUrl(): string
    {
        return $this->uriSigner->sign($this->urls->route('contao_h5p_clear'), new \DateTimeImmutable('+'.self::CLEAR_TTL.' seconds'));
    }

    public function isValid(Request $request): bool
    {
        return $request->query->has(self::EXPIRATION_PARAMETER) && $this->uriSigner->checkRequest($request);
    }

    /**
     * Ob die Signatur stimmt und nur die Frist vorbei ist.
     */
    public function isExpired(Request $request): bool
    {
        try {
            $this->uriSigner->verify($request);
        } catch (ExpiredSignedUriException) {
            return true;
        } catch (SignedUriException) {
        }

        return false;
    }

    public function isRestricted(Request $request): bool
    {
        return '1' === $request->query->get(self::RESTRICTED_PARAMETER);
    }

    public function isOfflineAllowed(Request $request): bool
    {
        return !$this->isRestricted($request) || '1' === $request->query->get(self::OFFLINE_PARAMETER);
    }

    public function ttl(bool $restricted = false): int
    {
        return $restricted ? min($this->embedUrlTtl, self::RESTRICTED_MAX_TTL) : $this->embedUrlTtl;
    }

    private function sign(string $route, int $elementId, bool $restricted, bool $offline): string
    {
        $parameters = ['element' => $elementId, self::RESTRICTED_PARAMETER => $restricted ? 1 : 0];

        if ($restricted && $offline) {
            $parameters[self::OFFLINE_PARAMETER] = 1;
        }

        $url = $this->urls->route($route, $parameters);

        return $this->uriSigner->sign($url, new \DateTimeImmutable('+'.$this->ttl($restricted).' seconds'));
    }
}
