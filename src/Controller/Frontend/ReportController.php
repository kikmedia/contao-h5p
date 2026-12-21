<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Controller\Frontend;

use Contao\CoreBundle\Csrf\ContaoCsrfTokenManager;
use Kikmedia\ContaoH5pBundle\Alert\PlayerAlert;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Csrf\CsrfToken;

/**
 * Meldung der Seite, wenn ein Player nicht geladen hat (h5p-resizer.js). Läuft auf der Seiten-Domain.
 */
final class ReportController
{
    public function __construct(
        private readonly PlayerAlert $alert,
        private readonly ContaoCsrfTokenManager $csrfTokenManager,
        private readonly string $csrfTokenName,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken($this->csrfTokenName, $request->request->getString('REQUEST_TOKEN')))) {
            throw new AccessDeniedHttpException('Ungültiges Request-Token.');
        }

        $page = $request->request->getString('page');

        $page = 1 === preg_match('#^/[A-Za-z0-9._~/%-]{0,200}$#', $page) ? $request->getSchemeAndHttpHost().$page : '(unbekannt)';

        $this->alert->send('Ein Gerät konnte eine Übung nicht laden.', [
            'Seite' => $page,
            'Gerät online' => $request->request->getBoolean('online') ? 'ja' : 'nein',
        ]);

        return new Response('', Response::HTTP_NO_CONTENT, ['Cache-Control' => 'no-store']);
    }
}
