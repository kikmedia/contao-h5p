<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Storage;

use Symfony\Component\Filesystem\Path;

final class StoragePaths
{
    private readonly string $root;

    public function __construct(string $storageDir)
    {
        $this->root = Path::canonicalize($storageDir);
    }

    public function root(): string
    {
        return $this->root;
    }

    public function libraries(): string
    {
        return $this->root.'/libraries';
    }

    public function content(): string
    {
        return $this->root.'/content';
    }

    public function contentDir(int $contentId): string
    {
        return $this->content().'/'.$contentId;
    }

    public function tmp(): string
    {
        return $this->root.'/tmp';
    }

    public function editorTmp(): string
    {
        return $this->root.'/editor';
    }

    public function exports(): string
    {
        return $this->root.'/exports';
    }

    /**
     * @throws UnsafePathException
     */
    public function resolve(string $base, string $relative): string
    {
        $base = Path::canonicalize($base);

        if (
            '' === $relative
            || str_contains($relative, "\0")
            || str_contains($relative, '%')
            || str_contains($relative, '\\')
            || Path::isAbsolute($relative)
        ) {
            throw new UnsafePathException(\sprintf('Unzulässiger Pfad: %s', $relative));
        }

        $path = Path::canonicalize(Path::join($base, $relative));

        if (!Path::isBasePath($base, $path) || $path === $base) {
            throw new UnsafePathException(\sprintf('Pfad liegt außerhalb des erlaubten Ordners: %s', $relative));
        }

        if (!Path::isBasePath($this->root, $path)) {
            throw new UnsafePathException(\sprintf('Pfad liegt außerhalb des H5P-Speichers: %s', $relative));
        }

        return $path;
    }

    /**
     * @throws UnsafePathException
     */
    public function assertInside(string $base, string $path): string
    {
        $base = Path::canonicalize($base);
        $path = Path::canonicalize($path);

        if (!Path::isBasePath($base, $path) || !Path::isBasePath($this->root, $path)) {
            throw new UnsafePathException(\sprintf('Pfad liegt außerhalb des erlaubten Ordners: %s', $path));
        }

        return $path;
    }
}
