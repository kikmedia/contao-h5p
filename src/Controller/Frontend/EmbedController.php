<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Controller\Frontend;

use Kikmedia\ContaoH5pBundle\H5p\ContentTitle;
use Kikmedia\ContaoH5pBundle\H5p\PlayerBuilder;
use Kikmedia\ContaoH5pBundle\Repository\H5pRepository;
use Kikmedia\ContaoH5pBundle\Security\ContentAccessToken;
use Kikmedia\ContaoH5pBundle\Security\EmbedUrlSigner;
use Kikmedia\ContaoH5pBundle\Security\PlayerContentSecurityPolicy;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

final class EmbedController
{
    public function __construct(
        private readonly PlayerAccess $access,
        private readonly PlayerBuilder $builder,
        private readonly H5pRepository $repository,
        private readonly EmbedUrlSigner $signer,
        private readonly ContentAccessToken $accessToken,
        private readonly PlayerContentSecurityPolicy $csp,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly Environment $twig,
    ) {
    }

    public function __invoke(Request $request, int $element): Response
    {
        $checked = $this->access->check($request, $element);
        $content = $this->builder->loadContent($checked['contentId']);

        if (null === $content) {
            throw new NotFoundHttpException();
        }

        $row = $this->repository->findContentWithLibrary($checked['contentId']) ?? [];
        $restricted = $checked['restricted'];
        $offline = $checked['offline'];
        $player = $this->builder->build(
            $content,
            (bool) ($row['showFrame'] ?? false),
            (bool) ($row['showCopyright'] ?? true),
            $offline ? $this->signer->manifestUrl($element, $restricted, true) : '',
            $restricted,
            $offline,
        );

        $response = new Response($this->twig->render('@Contao/h5p/embed.html.twig', [
            'title' => ContentTitle::decode((string) $content['title']),
            'content_id' => (int) $content['id'],
            'integration_json' => self::encode($player['integration']),
            'scripts' => $player['scripts'],
            'styles' => $player['styles'],
            'language' => (string) ($content['language'] ?: 'de'),
        ]));

        $this->csp->applyToPage($response);

        $response->headers->set('X-H5P-Content', (string) (int) $content['id']);

        $response->setPrivate();

        $path = $this->urlGenerator->generate('contao_h5p_files', ['path' => 'content/'.$content['id'].'/x']);
        $response->headers->setCookie($this->accessToken->cookie((int) $content['id'], substr($path, 0, -1), $restricted, $offline));

        if (!$offline) {
            $response->headers->addCacheControlDirective('no-store');
        } else {
            $response->headers->addCacheControlDirective('no-cache');
        }

        return $response;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function encode(array $data): string
    {
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);

        return str_replace('{{', '{\u007b', $json);
    }
}
