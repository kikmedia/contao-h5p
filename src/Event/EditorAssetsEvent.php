<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Event;

/**
 * Sammelt zusätzliche Stylesheets für die Editor-Seite auf der H5P-Subdomain (z. B. Hausfarben).
 * Skripte sind absichtlich nicht vorgesehen: Neuer Code kommt nur über geprüfte Bibliotheken.
 */
final class EditorAssetsEvent
{
    /**
     * @var array<string, string> Name => absoluter Dateipfad
     */
    private array $stylesheets = [];

    public function __construct(public readonly string $library)
    {
    }

    /**
     * @param string $name kleine Buchstaben, Ziffern und Bindestriche, höchstens 40 Zeichen
     * @param string $file absoluter Pfad zu einer lesbaren .css-Datei
     */
    public function addStylesheet(string $name, string $file): void
    {
        if (1 !== preg_match('/^[a-z0-9-]{1,40}$/', $name)) {
            throw new \InvalidArgumentException(\sprintf('Ungültiger Stylesheet-Name "%s".', $name));
        }

        if (!str_ends_with($file, '.css') || !is_file($file) || !is_readable($file) || is_link($file)) {
            throw new \InvalidArgumentException(\sprintf('Stylesheet "%s" ist keine lesbare .css-Datei.', $name));
        }

        $this->stylesheets[$name] = $file;
    }

    /**
     * @return array<string, string>
     */
    public function stylesheets(): array
    {
        return $this->stylesheets;
    }
}
