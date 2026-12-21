<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Tests\EventListener;

use Contao\CoreBundle\Framework\Adapter;
use Contao\CoreBundle\Framework\ContaoFramework;
use Kikmedia\ContaoH5pBundle\EventListener\PlayerHostListener;
use Kikmedia\ContaoH5pBundle\H5p\EmbedHost;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class PlayerHostListenerTest extends TestCase
{
    /**
     * @return iterable<string, array{string|null, string, string, int|null}>
     */
    public static function requests(): iterable
    {
        yield 'Player auf Subdomain, https' => ['h5p.example.org', 'https://h5p.example.org/_h5p/embed/1', 'contao_h5p_embed', null];
        yield 'Player auf Subdomain, http' => ['h5p.example.org', 'http://h5p.example.org/_h5p/embed/1', 'contao_h5p_embed', 400];
        yield 'Player auf Hauptdomain' => ['h5p.example.org', 'https://www.example.org/_h5p/embed/1', 'contao_h5p_embed', 404];
        yield 'Dateien auf Hauptdomain' => ['h5p.example.org', 'https://www.example.org/_h5p/files/content/1/a.png', 'contao_h5p_files', 404];
        yield 'Contao-Seite auf Subdomain' => ['h5p.example.org', 'https://h5p.example.org/', 'tl_page.1', 404];
        yield 'Backend auf Subdomain' => ['h5p.example.org', 'https://h5p.example.org/contao', 'contao_backend', 404];
        yield 'Upload auf Subdomain' => ['h5p.example.org', 'https://h5p.example.org/contao/h5p/upload', 'contao_h5p_backend_upload', 404];
        yield 'Upload auf Hauptdomain' => ['h5p.example.org', 'https://www.example.org/contao/h5p/upload', 'contao_h5p_backend_upload', null];
        yield 'Meldung auf Subdomain' => ['h5p.example.org', 'https://h5p.example.org/_contao-h5p/meldung', 'contao_h5p_report', 404];
        yield 'Meldung auf Hauptdomain' => ['h5p.example.org', 'https://www.example.org/_contao-h5p/meldung', 'contao_h5p_report', null];
        yield 'Contao-Seite auf Hauptdomain' => ['h5p.example.org', 'https://www.example.org/', 'tl_page.1', null];
        yield 'Ohne Subdomain: Player gesperrt' => [null, 'https://www.example.org/_h5p/embed/1', 'contao_h5p_embed', 404];
        yield 'Ohne Subdomain: Seite normal' => [null, 'https://www.example.org/', 'tl_page.1', null];
        yield 'Ungültiger Eintrag (keine Subdomain)' => ['example.org', 'https://example.org/_h5p/embed/1', 'contao_h5p_embed', 404];
        yield 'Host in Großbuchstaben' => ['h5p.example.org', 'https://H5P.Example.org/_h5p/sw.js', 'contao_h5p_service_worker', null];
    }

    #[DataProvider('requests')]
    public function testRequest(string|null $setting, string $url, string $route, int|null $status): void
    {
        $request = Request::create($url);
        $request->attributes->set('_route', $route);
        $event = new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST);

        (new PlayerHostListener($this->embedHost($setting)))->onRequest($event);

        $this->assertSame($status, $event->getResponse()?->getStatusCode());
    }

    /**
     * @return iterable<string, array{string|null, string, int|null}>
     */
    public static function insecureRequests(): iterable
    {
        yield 'http auf Subdomain' => ['h5p.example.org', 'http://h5p.example.org/_h5p/embed/1', 400];
        yield 'http auf Hauptdomain' => ['h5p.example.org', 'http://www.example.org/_h5p/embed/1', 404];
        yield 'ohne Subdomain' => [null, 'http://www.example.org/_h5p/embed/1', 404];
        yield 'https bleibt dem Router' => ['h5p.example.org', 'https://h5p.example.org/_h5p/embed/1', null];
        yield 'andere Pfade unberührt' => ['h5p.example.org', 'http://www.example.org/seite', null];
    }

    #[DataProvider('insecureRequests')]
    public function testInsecureRequestBeforeRouting(string|null $setting, string $url, int|null $status): void
    {
        $event = new RequestEvent($this->createStub(HttpKernelInterface::class), Request::create($url), HttpKernelInterface::MAIN_REQUEST);

        (new PlayerHostListener($this->embedHost($setting)))->onInsecureRequest($event);

        $this->assertSame($status, $event->getResponse()?->getStatusCode());
    }

    public function testHstsOnlyOnPlayerResponses(): void
    {
        $listener = new PlayerHostListener($this->embedHost('h5p.example.org'));

        $request = Request::create('https://h5p.example.org/_h5p/embed/1');
        $request->attributes->set('_route', 'contao_h5p_embed');
        $event = new ResponseEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, new Response());
        $listener->onResponse($event);
        $this->assertSame(PlayerHostListener::HSTS, $event->getResponse()->headers->get('Strict-Transport-Security'));

        $request = Request::create('https://www.example.org/_h5p/embed/1');
        $request->attributes->set('_route', 'contao_h5p_embed');
        $event = new ResponseEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, new Response());
        $listener->onResponse($event);
        $this->assertFalse($event->getResponse()->headers->has('Strict-Transport-Security'));

        $request = Request::create('https://www.example.org/');
        $request->attributes->set('_route', 'tl_page.1');
        $event = new ResponseEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, new Response());
        $listener->onResponse($event);
        $this->assertFalse($event->getResponse()->headers->has('Strict-Transport-Security'));
    }

    public function testReferrerPolicyOverridesContaoDefaultOnlyForPlayer(): void
    {
        $listener = new PlayerHostListener($this->embedHost('h5p.example.org'));
        $contao = 'no-referrer-when-downgrade, strict-origin-when-cross-origin';

        foreach ([
            ['https://h5p.example.org/_h5p/embed/1', 'contao_h5p_embed', 'no-referrer'],
            ['https://h5p.example.org/_h5p/files/content/1/a.png', 'contao_h5p_files', 'no-referrer'],
            ['https://www.example.org/', 'tl_page.1', $contao],
        ] as [$url, $route, $expected]) {
            $request = Request::create($url);
            $request->attributes->set('_route', $route);
            $event = new ResponseEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, new Response('', 200, ['Referrer-Policy' => $contao]));
            $listener->onResponse($event);
            $this->assertSame($expected, $event->getResponse()->headers->get('Referrer-Policy'));
        }
    }

    public function testForbidsRewritingPlayerFilesOnly(): void
    {
        $listener = new PlayerHostListener($this->embedHost('h5p.example.org'));

        foreach ([
            ['https://h5p.example.org/_h5p/files/libraries/H5P.Image-1.1/image.js', 'contao_h5p_files', true],
            ['https://www.example.org/', 'tl_page.1', false],
        ] as [$url, $route, $expected]) {
            $request = Request::create($url);
            $request->attributes->set('_route', $route);
            $response = new Response('', 200, ['Cache-Control' => 'public, max-age=31536000, immutable']);
            $listener->onResponse(new ResponseEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, $response));

            $this->assertSame($expected, $response->headers->hasCacheControlDirective('no-transform'));
            $this->assertSame('31536000', $response->headers->getCacheControlDirective('max-age'));
            $this->assertTrue($response->headers->hasCacheControlDirective('public'));
        }
    }

    public function testErrorsOnSubdomainWithoutContaoErrorPage(): void
    {
        $request = Request::create('https://h5p.example.org/gibt-es-nicht');
        $event = new ExceptionEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, new NotFoundHttpException());

        (new PlayerHostListener($this->embedHost('h5p.example.org')))->onException($event);

        $this->assertSame(404, $event->getResponse()?->getStatusCode());
        $this->assertSame('', $event->getResponse()->getContent());
    }

    private function embedHost(string|null $setting): EmbedHost
    {
        $config = $this->createStub(Adapter::class);
        $config->method('__call')->willReturn($setting);

        $framework = $this->createStub(ContaoFramework::class);
        $framework->method('getAdapter')->willReturn($config);

        return new EmbedHost($framework);
    }
}
