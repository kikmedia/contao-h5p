<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Event;

/**
 * Nach dem Speichern eines Inhalts aus einem Editor. contao-h5p erhöht damit die Offline-Version.
 */
final class ContentSavedEvent
{
    public function __construct(
        public readonly int $contentId,
        public readonly bool $created,
    ) {
    }
}
