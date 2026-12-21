<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\H5p;

use Kikmedia\ContaoH5pBundle\Event\PlayerStylesheetsEvent;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Zusätzliche Stylesheets für den Player, eingesammelt über {@see PlayerStylesheetsEvent}.
 */
class PlayerStylesheets
{
    /**
     * @var array<string, string>|null
     */
    private array|null $stylesheets = null;

    public function __construct(private readonly EventDispatcherInterface $dispatcher)
    {
    }

    /**
     * @return array<string, string> Name => Dateipfad
     */
    public function all(): array
    {
        if (null === $this->stylesheets) {
            $event = new PlayerStylesheetsEvent();
            $this->dispatcher->dispatch($event);
            $this->stylesheets = $event->all();
        }

        return $this->stylesheets;
    }

    public function path(string $name): string|null
    {
        return $this->all()[$name] ?? null;
    }

    /**
     * Kurze Prüfsumme als Versionsnummer, weil der Service Worker Stylesheets zuerst aus dem Speicher nimmt.
     */
    public function version(string $name): string
    {
        $path = $this->path($name);

        return null === $path ? '' : substr((string) hash_file('sha256', $path), 0, 12);
    }
}
