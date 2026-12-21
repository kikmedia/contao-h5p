<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\EventListener;

use Kikmedia\ContaoH5pBundle\Event\ContentSavedEvent;
use Kikmedia\ContaoH5pBundle\Repository\H5pRepository;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Neue Offline-Version, damit Browser gespeicherte Kopien eines geänderten Inhalts verwerfen.
 */
#[AsEventListener]
final class OfflineVersionListener
{
    public function __construct(private readonly H5pRepository $repository)
    {
    }

    public function __invoke(ContentSavedEvent $event): void
    {
        $this->repository->increaseOfflineVersion($event->contentId);
    }
}
