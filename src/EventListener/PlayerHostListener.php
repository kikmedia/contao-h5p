<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\EventListener;

use Kikmedia\ContaoH5pBundle\H5p\EmbedHost;
use Kikmedia\ContaoH5pBundle\Security\ExpiredAccessException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

final class PlayerHostListener
{
    public const HSTS = 'max-age=31536000';

    private const PATH_PREFIX = '/_h5p/';

    public function __construct(private readonly EmbedHost $embedHost)
    {
    }

    public static function isPlayerRoute(Request $request): bool
    {
        $route = (string) $request->attributes->get('_route', '');

        // Upload (Backend) und Störungsmeldung laufen auf der Seiten-Domain.
        return str_starts_with($route, 'contao_h5p_') && !\in_array($route, ['contao_h5p_backend_upload', 'contao_h5p_report'], true);
    }

    #[AsEventListener(event: KernelEvents::REQUEST, priority: 40)]
    public function onInsecureRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (!$event->isMainRequest() || $request->isSecure() || !str_starts_with($request->getPathInfo(), self::PATH_PREFIX)) {
            return;
        }

        try {
            $embedHost = $this->embedHost->get();
        } catch (\Throwable) {
            $embedHost = null;
        }

        $onEmbedHost = null !== $embedHost && strtolower($request->getHost()) === $embedHost;
        $event->setResponse(self::plain($onEmbedHost ? Response::HTTP_BAD_REQUEST : Response::HTTP_NOT_FOUND));
    }

    #[AsEventListener(event: KernelEvents::REQUEST, priority: 24)]
    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $isPlayerRoute = self::isPlayerRoute($request);

        try {
            $embedHost = $this->embedHost->get();
        } catch (\Throwable) {
            $embedHost = null;
        }

        $onEmbedHost = null !== $embedHost && strtolower($request->getHost()) === $embedHost;

        if ($onEmbedHost !== $isPlayerRoute) {
            $event->setResponse(self::plain(Response::HTTP_NOT_FOUND));

            return;
        }

        if ($onEmbedHost && !$request->isSecure()) {
            $event->setResponse(self::plain(Response::HTTP_BAD_REQUEST));
        }
    }

    #[AsEventListener(event: KernelEvents::EXCEPTION, priority: 128)]
    public function onException(ExceptionEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        try {
            $embedHost = $this->embedHost->get();
        } catch (\Throwable) {
            return;
        }

        if (null === $embedHost || strtolower($event->getRequest()->getHost()) !== $embedHost) {
            return;
        }

        $exception = $event->getThrowable();
        $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : Response::HTTP_INTERNAL_SERVER_ERROR;
        $response = self::plain($status);

        if ($exception instanceof ExpiredAccessException) {
            $response->headers->set(ExpiredAccessException::HEADER, '1');
        }

        $event->setResponse($response);
        $event->allowCustomResponseCode();
    }

    #[AsEventListener(event: KernelEvents::RESPONSE, priority: -16)]
    public function onResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();

        if (!$event->isMainRequest() || !self::isPlayerRoute($request) || !$request->isSecure()) {
            return;
        }

        try {
            $embedHost = $this->embedHost->get();
        } catch (\Throwable) {
            return;
        }

        if (null === $embedHost || strtolower($request->getHost()) !== $embedHost) {
            return;
        }

        $headers = $event->getResponse()->headers;
        $headers->set('Strict-Transport-Security', self::HSTS);

        $headers->set('Referrer-Policy', 'no-referrer');

        // Beschleuniger wie PageSpeed benennen Dateien sonst um, offline fehlen sie dann im Speicher.
        $headers->addCacheControlDirective('no-transform');
    }

    private static function plain(int $status): Response
    {
        $response = new Response('', $status, ['Content-Type' => 'text/plain; charset=utf-8']);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
