<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Controller\Frontend;

use Kikmedia\ContaoH5pBundle\Security\PlayerContentSecurityPolicy;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ServiceWorkerController
{
    public function __construct(private readonly PlayerContentSecurityPolicy $csp)
    {
    }

    public function __invoke(Request $request): Response
    {
        $source = file_get_contents(\dirname(__DIR__, 3).'/public/h5p-sw.js');

        if (false === $source) {
            throw new NotFoundHttpException();
        }

        $response = new Response($source);
        $response->headers->set('Content-Type', 'text/javascript; charset=utf-8');
        $this->csp->applyCommon($response);
        $response->headers->set('Cache-Control', 'no-cache');

        return $response;
    }
}
