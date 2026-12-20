<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Controller\Frontend;

use Kikmedia\ContaoH5pBundle\H5p\H5pUrls;
use Kikmedia\ContaoH5pBundle\Security\EmbedUrlSigner;
use Kikmedia\ContaoH5pBundle\Security\PlayerContentSecurityPolicy;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Twig\Environment;

/**
 * Löscht alle im Browser gespeicherten Inhalte, z. B. nach dem Abmelden. Die Signatur verhindert, dass fremde Seiten das auslösen.
 */
final class ClearController
{
    public function __construct(
        private readonly EmbedUrlSigner $signer,
        private readonly H5pUrls $urls,
        private readonly PlayerContentSecurityPolicy $csp,
        private readonly Environment $twig,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        if (!$this->signer->isValid($request)) {
            throw new AccessDeniedHttpException('Ungültige oder abgelaufene Signatur.');
        }

        $response = new Response($this->twig->render('@Contao/h5p/clear.html.twig', ['script' => $this->urls->script('h5p-clear.js')]));
        $this->csp->applyToPage($response);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
