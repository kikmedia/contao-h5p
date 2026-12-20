<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Event;

/**
 * Wird auf der Contao-Seite ausgelöst, wenn ein geschütztes Element ausgegeben wird. Ohne Antwort bleibt es bei „nein“:
 * Der Inhalt wird dann nicht im Browser gespeichert. Zuhörer prüfen selbst, wer gerade angemeldet ist.
 */
final class OfflineStorageEvent
{
    private bool $allowed = false;

    public function __construct(
        public readonly int $elementId,
        public readonly int $contentId,
    ) {
    }

    public function allow(): void
    {
        $this->allowed = true;
    }

    public function isAllowed(): bool
    {
        return $this->allowed;
    }
}
