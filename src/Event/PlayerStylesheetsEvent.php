<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Event;

/**
 * Sammelt zusätzliche Stylesheets für den Player, z. B. größere Antwortfelder für Kinder.
 * Sie werden nach den Stylesheets der H5P-Bibliotheken geladen und auch offline gespeichert.
 * Der Player liefert sie unter /_h5p/style/{name}.css auf der H5P-Subdomain aus.
 */
final class PlayerStylesheetsEvent
{
    /**
     * @var array<string, string> Name => absoluter Dateipfad
     */
    private array $stylesheets = [];

    /**
     * @param string $name kleine Buchstaben, Ziffern und Bindestriche, höchstens 40 Zeichen
     * @param string $file absoluter Pfad zu einer lesbaren .css-Datei
     */
    public function add(string $name, string $file): void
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
    public function all(): array
    {
        return $this->stylesheets;
    }
}
