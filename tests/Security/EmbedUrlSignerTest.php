<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Tests\Security;

use Contao\CoreBundle\Framework\Adapter;
use Contao\CoreBundle\Framework\ContaoFramework;
use Kikmedia\ContaoH5pBundle\H5p\EmbedHost;
use Kikmedia\ContaoH5pBundle\H5p\H5pUrls;
use Kikmedia\ContaoH5pBundle\Security\EmbedUrlSigner;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

final class EmbedUrlSignerTest extends TestCase
{
    public function testUrlsPointToHttpsSubdomainAndExpire(): void
    {
        $url = $this->signer()->embedUrl(12, false);

        $this->assertStringStartsWith('https://h5p.example.org/_h5p/embed/12?', $url);
        $this->assertStringContainsString('_expiration=', $url);
        $this->assertTrue($this->signer()->isValid(Request::create($url)));
        $this->assertFalse($this->signer()->isRestricted(Request::create($url)));
    }

    public function testRestrictedFlagIsSigned(): void
    {
        $url = $this->signer()->embedUrl(12, true);
        $this->assertTrue($this->signer()->isRestricted(Request::create($url)));

        $this->assertFalse($this->signer()->isValid(Request::create(str_replace('r=1', 'r=0', $url))));
    }

    public function testRestrictedUrlsExpireWithinAnHour(): void
    {
        $url = $this->signer()->embedUrl(12, true);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertLessThanOrEqual(time() + EmbedUrlSigner::RESTRICTED_MAX_TTL, (int) $query['_expiration']);
        $this->assertSame(3600, $this->signer()->ttl(false));
    }

    public function testRejectsUrlWithoutExpiration(): void
    {
        $uriSigner = new UriSigner('secret');
        $url = $uriSigner->sign('https://h5p.example.org/_h5p/embed/12?r=0');

        $this->assertFalse($this->signer($uriSigner)->isValid(Request::create($url)));
    }

    public function testRejectsExpiredUrl(): void
    {
        $uriSigner = new UriSigner('secret');
        $url = $uriSigner->sign('https://h5p.example.org/_h5p/embed/12?r=0', new \DateTimeImmutable('-1 minute'));

        $this->assertFalse($this->signer($uriSigner)->isValid(Request::create($url)));
    }

    public function testOfflinePermissionIsSigned(): void
    {
        $signer = $this->signer();
        $denied = $signer->embedUrl(12, true);
        $allowed = $signer->embedUrl(12, true, true);

        $this->assertFalse($signer->isOfflineAllowed(Request::create($denied)));
        $this->assertTrue($signer->isOfflineAllowed(Request::create($allowed)));
        $this->assertTrue($signer->isValid(Request::create($allowed)));
        $this->assertTrue($signer->isOfflineAllowed(Request::create($signer->embedUrl(12, false))));

        $this->assertFalse($signer->isValid(Request::create($denied.'&o=1')));
        $this->assertFalse($signer->isValid(Request::create(str_replace('/embed/12', '/embed/13', $allowed))));
        $this->assertFalse($signer->isValid(Request::create(str_replace('/embed/', '/manifest/', $allowed))));
    }

    public function testClearUrlExpiresQuickly(): void
    {
        $url = $this->signer()->clearUrl();
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertStringStartsWith('https://h5p.example.org/_h5p/clear?', $url);
        $this->assertTrue($this->signer()->isValid(Request::create($url)));
        $this->assertLessThanOrEqual(time() + 300, (int) $query['_expiration']);
    }

    public function testDistinguishesExpiredFromForged(): void
    {
        $uriSigner = new UriSigner('secret');
        $expired = $uriSigner->sign('https://h5p.example.org/_h5p/embed/12?r=1', new \DateTimeImmutable('-1 minute'));
        $signer = $this->signer($uriSigner);

        $this->assertTrue($signer->isExpired(Request::create($expired)));
        $this->assertFalse($signer->isExpired(Request::create($expired.'&o=1')));
        $this->assertFalse($signer->isExpired(Request::create('https://h5p.example.org/_h5p/embed/12?r=1')));
        $this->assertFalse($signer->isExpired(Request::create($signer->embedUrl(12, true))));
    }

    private function signer(UriSigner|null $uriSigner = null): EmbedUrlSigner
    {
        $routes = new RouteCollection();
        $routes->add('contao_h5p_embed', new Route('/_h5p/embed/{element}'));
        $routes->add('contao_h5p_manifest', new Route('/_h5p/manifest/{element}'));

        $routes->add('contao_h5p_clear', new Route('/_h5p/clear'));

        $config = $this->createStub(Adapter::class);
        $config->method('__call')->willReturn('h5p.example.org');
        $framework = $this->createStub(ContaoFramework::class);
        $framework->method('getAdapter')->willReturn($config);

        $urls = new H5pUrls(new UrlGenerator($routes, new RequestContext()), new EmbedHost($framework));

        return new EmbedUrlSigner($uriSigner ?? new UriSigner('secret'), $urls, 3600);
    }
}
