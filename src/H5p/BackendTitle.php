<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\H5p;

use Contao\CoreBundle\ContaoCoreBundle;

/**
 * Titel werden HTML-kodiert gespeichert (ContentTitle). Contao 5.7 gibt Listen, Auswahlfelder und die
 * Detailansicht unverändert aus, Contao 6 maskiert sie selbst. Diese Klasse liefert für jede Stelle den
 * Wert, der am Ende genau einmal kodiert im Browser ankommt.
 */
final class BackendTitle
{
    public function __construct(private readonly bool $contaoEscapes)
    {
    }

    public static function forInstalledContao(): self
    {
        return new self(version_compare(ContaoCoreBundle::getVersion(), '6.0.0-dev', '>='));
    }

    /**
     * Für label_callback: Contao übernimmt das Ergebnis in beiden Versionen als HTML.
     */
    public function label(string $stored): string
    {
        return ContentTitle::encode(ContentTitle::decode($stored));
    }

    /**
     * Für Auswahloptionen und die Detailansicht.
     */
    public function value(string $stored): string
    {
        $plain = ContentTitle::decode($stored);

        return $this->contaoEscapes ? $plain : ContentTitle::encode($plain);
    }

    /**
     * Für das Eingabefeld: Das Widget maskiert in beiden Versionen selbst.
     */
    public function fieldValue(string $stored): string
    {
        return ContentTitle::decode($stored);
    }

    /**
     * Beim Speichern wieder in die einheitliche, kodierte Form bringen.
     */
    public function storeValue(string $submitted): string
    {
        return ContentTitle::encode(ContentTitle::decode($submitted));
    }
}
