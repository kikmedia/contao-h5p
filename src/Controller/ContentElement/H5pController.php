<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Controller\ContentElement;

use Contao\ContentModel;
use Contao\CoreBundle\Controller\ContentElement\AbstractContentElementController;
use Contao\CoreBundle\DependencyInjection\Attribute\AsContentElement;
use Contao\CoreBundle\Twig\FragmentTemplate;
use Kikmedia\ContaoH5pBundle\Event\OfflineStorageEvent;
use Kikmedia\ContaoH5pBundle\H5p\ContentTitle;
use Kikmedia\ContaoH5pBundle\H5p\H5pUrls;
use Kikmedia\ContaoH5pBundle\Repository\H5pRepository;
use Kikmedia\ContaoH5pBundle\Security\EmbedUrlSigner;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

#[AsContentElement('h5p', category: 'media')]
final class H5pController extends AbstractContentElementController
{
    public const SANDBOX = 'allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox';

    public function __construct(
        private readonly H5pRepository $repository,
        private readonly EmbedUrlSigner $signer,
        private readonly H5pUrls $urls,
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {
    }

    protected function getResponse(FragmentTemplate $template, ContentModel $model, Request $request): Response
    {
        $template->set('embed_url', null);
        $template->set('missing_embed_host', false);

        if (!$this->urls->hasEmbedHost()) {
            $template->set('missing_embed_host', $this->isBackendScope($request));

            return $template->getResponse();
        }

        $contentId = (int) $model->h5pContent;
        $content = $contentId > 0 ? $this->repository->findContentWithLibrary($contentId) : null;
        $context = $this->repository->findElementContext((int) $model->id);

        if (null === $content || !$content['published'] || null === $context) {
            return $template->getResponse();
        }

        $restricted = $context['restricted'];

        $offline = false;

        if ($restricted) {
            $event = new OfflineStorageEvent((int) $model->id, $contentId);
            $this->eventDispatcher->dispatch($event);
            $offline = $event->isAllowed();
        }

        $template->set('embed_url', $this->signer->embedUrl((int) $model->id, $restricted, $offline));

        $template->set('h5p_title', ContentTitle::decode((string) $content['title']));
        $template->set('player_origin', $this->urls->playerOrigin());
        $template->set('sandbox', self::SANDBOX);

        $response = $template->getResponse();

        $maxAge = max(60, intdiv($this->signer->ttl($restricted), 2));
        $response->setMaxAge($maxAge);

        if ($restricted) {
            $response->setPrivate();
        } else {
            $response->setSharedMaxAge($maxAge);
        }

        return $response;
    }
}
