<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Editor;

/**
 * Eine geprüfte Datei aus dem Editor, bereit zum Speichern. Name und Typ vergibt der Aufrufer, nicht der Browser.
 */
final class EditorFile
{
    public const TYPES = ['image', 'audio', 'video', 'file'];

    public function __construct(
        public readonly string $type,
        public readonly string $name,
        public readonly string $sourcePath,
        public readonly int $maxBytes,
    ) {
        if (!\in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException('Unbekannter Dateityp.');
        }

        if (1 !== preg_match('/^[a-z0-9][a-z0-9-]{0,99}\.[a-z0-9]{1,8}$/', $name)) {
            throw new \InvalidArgumentException('Ungültiger Dateiname.');
        }

        if (!\Kikmedia\ContaoH5pBundle\H5p\ContaoFileStorage::isContentFile($name)) {
            throw new \InvalidArgumentException('Dateityp ist für Inhalte nicht erlaubt.');
        }

        if ($maxBytes < 1) {
            throw new \InvalidArgumentException('Ungültige Größengrenze.');
        }
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function relativePath(): string
    {
        return $this->type.'s/'.$this->name;
    }
}
