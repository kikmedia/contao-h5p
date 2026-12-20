<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Security;

use Kikmedia\ContaoH5pBundle\H5p\EmbedHost;
use Kikmedia\ContaoH5pBundle\Repository\H5pRepository;
use Symfony\Component\HttpFoundation\Response;

final class PlayerContentSecurityPolicy
{
    public function __construct(
        private readonly H5pRepository $repository,
        private readonly EmbedHost $embedHost,
    ) {
    }

    public function applyToPage(Response $response): void
    {
        $directives = [
            "default-src 'none'",
            "script-src 'self'",
            "script-src-attr 'none'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob:",
            "media-src 'self' blob:",
            "font-src 'self' data:",
            "connect-src 'self'",
            "worker-src 'self'",
            "manifest-src 'none'",
            "frame-src 'none'",
            "child-src 'none'",
            "object-src 'none'",
            "base-uri 'none'",
            "form-action 'none'",
            'frame-ancestors '.$this->frameAncestors(),
            'upgrade-insecure-requests',
        ];

        $response->headers->set('Content-Security-Policy', implode('; ', $directives));
        $this->applyCommon($response);

        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        $response->headers->set('Permissions-Policy', 'fullscreen=(self), autoplay=(self), camera=(), microphone=(), geolocation=(), payment=(), usb=(), serial=(), hid=(), midi=(), display-capture=()');
    }

    public function applyToFile(Response $response): void
    {
        $response->headers->set('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox");
        $this->applyCommon($response);
        $response->headers->set('Cross-Origin-Resource-Policy', 'same-origin');
    }

    public function applyCommon(Response $response): void
    {
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
    }

    public function frameAncestors(): string
    {
        $sources = [];
        $parent = $this->embedHost->parentDomain();

        if (null !== $parent) {
            $sources[] = 'https://'.$parent;
            $sources[] = 'https://*.'.$parent;
        }

        foreach ($this->repository->findRootDomains() as $root) {
            $dns = strtolower($root['dns']);

            if ($root['useSSL'] && 1 === preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/', $dns)) {
                $sources[] = 'https://'.$dns;
            }
        }

        return [] === $sources ? "'none'" : implode(' ', array_values(array_unique($sources)));
    }
}
