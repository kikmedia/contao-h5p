<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Controller\Frontend;

use Kikmedia\ContaoH5pBundle\H5p\PlayerBuilder;
use Kikmedia\ContaoH5pBundle\Repository\H5pRepository;
use Kikmedia\ContaoH5pBundle\Security\EmbedUrlSigner;
use Kikmedia\ContaoH5pBundle\Security\PlayerContentSecurityPolicy;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ManifestController
{
    public function __construct(
        private readonly PlayerAccess $access,
        private readonly PlayerBuilder $builder,
        private readonly EmbedUrlSigner $signer,
        private readonly PlayerContentSecurityPolicy $csp,
        private readonly H5pRepository $repository,
    ) {
    }

    public function __invoke(Request $request, int $element): JsonResponse
    {
        $checked = $this->access->check($request, $element);

        if (!$checked['offline']) {
            throw new NotFoundHttpException();
        }

        $content = $this->builder->loadContent($checked['contentId']);

        if (null === $content) {
            throw new NotFoundHttpException();
        }

        $urls = $this->builder->offlineUrls($content, $this->signer->embedUrl($element, $checked['restricted'], true));

        $row = $this->repository->findContentWithLibrary($checked['contentId']) ?? [];
        $response = new JsonResponse([
            'version' => 1,
            'contentId' => $checked['contentId'],
            'contentVersion' => (int) ($row['offlineVersion'] ?? 0),
            'urls' => $urls,
        ]);
        $response->setEncodingOptions(JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        $this->csp->applyCommon($response);

        return $response;
    }
}
