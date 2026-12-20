<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\H5p;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class H5pUrls
{
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly EmbedHost $embedHost,
    ) {
    }

    public function hasEmbedHost(): bool
    {
        return null !== $this->embedHost->get();
    }

    /**
     * @throws EmbedHostMissingException
     */
    public function playerOrigin(): string
    {
        $host = $this->embedHost->get();

        if (null === $host) {
            throw new EmbedHostMissingException('Keine H5P-Subdomain in System → Einstellungen eingetragen.');
        }

        return 'https://'.$host;
    }

    public function filesBase(): string
    {
        $marker = '/libraries/x';
        $url = $this->file(ltrim($marker, '/'));

        return substr($url, 0, -\strlen($marker));
    }

    public function file(string $relativePath): string
    {
        return $this->playerOrigin().$this->path('contao_h5p_files', ['path' => $relativePath]);
    }

    public function core(string $relativePath): string
    {
        return $this->playerOrigin().$this->path('contao_h5p_core', ['path' => $relativePath]);
    }

    public function coreScriptsBase(): string
    {
        $marker = '/x';

        return substr($this->core('js'.$marker), 0, -\strlen($marker));
    }

    public function script(string $file): string
    {
        // Versionsnummer, weil der Service Worker Skripte zuerst aus dem Speicher nimmt.
        $version = substr((string) hash_file('sha256', \dirname(__DIR__, 2).'/public/'.$file), 0, 12);

        return $this->playerOrigin().$this->path('contao_h5p_script', ['file' => $file]).'?ver='.$version;
    }

    /**
     * @param array<string, int|string> $parameters
     */
    public function route(string $name, array $parameters = []): string
    {
        return $this->playerOrigin().$this->path($name, $parameters);
    }

    /**
     * @param array<string, int|string> $parameters
     */
    private function path(string $name, array $parameters): string
    {
        return $this->urlGenerator->generate($name, $parameters, UrlGeneratorInterface::ABSOLUTE_PATH);
    }
}
