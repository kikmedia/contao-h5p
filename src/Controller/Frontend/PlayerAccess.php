<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Controller\Frontend;

use Kikmedia\ContaoH5pBundle\Repository\H5pRepository;
use Kikmedia\ContaoH5pBundle\Security\EmbedUrlSigner;
use Kikmedia\ContaoH5pBundle\Security\ExpiredAccessException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class PlayerAccess
{
    public function __construct(
        private readonly EmbedUrlSigner $signer,
        private readonly H5pRepository $repository,
    ) {
    }

    /**
     * @return array{element: array<string, mixed>, contentId: int, restricted: bool, offline: bool}
     */
    public function check(Request $request, int $elementId): array
    {
        if ($this->signer->isExpired($request)) {
            throw new ExpiredAccessException();
        }

        if (!$this->signer->isValid($request)) {
            throw new AccessDeniedHttpException('Ungültige oder abgelaufene Signatur.');
        }

        $context = $this->repository->findElementContext($elementId);

        if (null === $context || !$context['visible']) {
            throw new NotFoundHttpException();
        }

        $urlRestricted = $this->signer->isRestricted($request);

        if ($context['restricted'] && !$urlRestricted) {
            throw new AccessDeniedHttpException('Der Schutzstatus hat sich geändert.');
        }

        $contentId = (int) $context['element']['h5pContent'];
        $row = $this->repository->findContentWithLibrary($contentId);

        if (null === $row || !$row['published']) {
            throw new NotFoundHttpException();
        }

        return [
            'element' => $context['element'],
            'contentId' => $contentId,
            'restricted' => $urlRestricted || $context['restricted'],
            'offline' => $this->signer->isOfflineAllowed($request),
        ];
    }
}
