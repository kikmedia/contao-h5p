<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\H5p;

use enshrined\svgSanitize\Sanitizer;
use Kikmedia\ContaoH5pBundle\Editor\EditorFile;
use Kikmedia\ContaoH5pBundle\Editor\FileTooLargeException;
use Kikmedia\ContaoH5pBundle\Storage\StoragePaths;
use Kikmedia\ContaoH5pBundle\Storage\UnsafePathException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

final class ContaoFileStorage implements \H5PFileStorage
{
    private const CHUNK = 65536;

    private readonly Filesystem $filesystem;

    private int $unpackedBytes = 0;

    public function __construct(
        private readonly StoragePaths $paths,
        private readonly int $maxUnpackedSize = 500 * 1024 * 1024,
    ) {
        $this->filesystem = new Filesystem();
    }

    public function saveLibrary($library): void
    {
        $folder = self::libraryFolderName($library);
        $dest = $this->paths->resolve($this->paths->libraries(), $folder);
        $source = $this->paths->assertInside($this->paths->tmp(), (string) $library['uploadDirectory']);

        $this->filesystem->remove($dest);
        $this->copyTree($source, $dest);
    }

    public function deleteLibrary($library): void
    {
        // Absichtlich leer: H5PStorage ruft das nach einem Patch-Update für denselben Ordner auf.
    }

    /**
     * @param array<string, mixed> $library
     */
    public function removeLibraryFolder(array $library): void
    {
        $folder = self::libraryFolderName($library);
        $this->filesystem->remove($this->paths->resolve($this->paths->libraries(), $folder));
    }

    public function saveContent($source, $content): void
    {
        $dest = $this->paths->contentDir((int) $content['id']);
        $source = $this->paths->assertInside($this->paths->tmp(), (string) $source);

        $this->filesystem->remove($dest);
        $this->copyTree($source, $dest);

        $this->filesystem->remove($dest.'/content.json');
    }

    public function deleteContent($content): void
    {
        $this->filesystem->remove($this->paths->contentDir((int) $content['id']));
    }

    public function cloneContent($id, $newId): void
    {
        $source = $this->paths->contentDir((int) $id);

        if (is_dir($source)) {
            $this->copyTree($source, $this->paths->contentDir((int) $newId));
        }
    }

    public function getTmpPath(): string
    {
        $this->filesystem->mkdir($this->paths->tmp(), 0o750);

        return $this->paths->tmp().'/h5p-'.bin2hex(random_bytes(8));
    }

    public function exportContent($id, $target): void
    {
        throw new \LogicException('Export ist in Phase 1 nicht aktiviert.');
    }

    public function exportLibrary($library, $target): void
    {
        throw new \LogicException('Export ist in Phase 1 nicht aktiviert.');
    }

    public function saveExport($source, $filename): void
    {
        throw new \LogicException('Export ist in Phase 1 nicht aktiviert.');
    }

    public function deleteExport($filename): void
    {
    }

    public function hasExport($filename): bool
    {
        return false;
    }

    public function cacheAssets(&$files, $key): void
    {
    }

    public function getCachedAssets($key): ?array
    {
        return null;
    }

    public function deleteCachedAssets($keys): void
    {
    }

    public function getContent($file_path): string
    {
        $path = $this->paths->assertInside($this->paths->root(), (string) $file_path);
        $content = file_get_contents($path);

        if (false === $content) {
            throw new \RuntimeException('Datei konnte nicht gelesen werden.');
        }

        return $content;
    }

    /**
     * @param EditorFile $file
     * @return string Pfad relativ zum Inhalts- bzw. Editor-Ordner
     */
    public function saveFile($file, $contentId): string
    {
        if (!$file instanceof EditorFile) {
            throw new \InvalidArgumentException('Erwartet wird eine geprüfte EditorFile.');
        }

        $base = $this->targetDir((int) $contentId);
        $target = $this->paths->resolve($base, $file->relativePath());

        $this->filesystem->mkdir(\dirname($target), 0o750);
        $this->copyLimited($file->sourcePath, $target, $file->maxBytes);

        return $file->relativePath();
    }

    /**
     * @param string     $file   Pfad relativ zum Quellordner
     * @param string|int $fromId Inhalts-ID oder "editor" für den Editor-Ordner
     * @param int|string $toId   Inhalts-ID
     */
    public function cloneContentFile($file, $fromId, $toId): void
    {
        $from = (string) $fromId;

        if ('editor' === $from) {
            $sourceBase = $this->paths->editorTmp();
        } elseif (1 === preg_match('/^[1-9]\d{0,9}$/', $from)) {
            $sourceBase = $this->paths->contentDir((int) $from);
        } else {
            throw new UnsafePathException('Ungültige Quelle.');
        }

        if ((int) $toId < 1) {
            throw new UnsafePathException('Ungültiges Ziel.');
        }

        $source = $this->paths->resolve($sourceBase, (string) $file);
        $target = $this->paths->resolve($this->paths->contentDir((int) $toId), (string) $file);

        if (!self::isContentFile($target) || !is_file($source) || is_link($source) || file_exists($target)) {
            return;
        }

        $this->filesystem->mkdir(\dirname($target), 0o750);
        $this->filesystem->copy($source, $target);
    }

    /**
     * Übernimmt die Dateien eines entpackten Pakets in den Editor-Ordner (oder einen Inhalt).
     *
     * @return null wie H5PDefaultStorage
     */
    public function moveContentDirectory($source, $contentId = null) // @phpstan-ignore method.childReturnType
    {
        if (null === $source) {
            return null;
        }

        $source = $this->paths->assertInside($this->paths->tmp(), (string) $source).'/content';

        if (!is_dir($source)) {
            return null;
        }

        $target = $this->targetDir((int) $contentId);
        $this->copyTree($source, $target, true);
        $this->filesystem->remove($target.'/content.json');

        return null;
    }

    public function contentSize(int $contentId): int
    {
        $dir = $this->paths->contentDir($contentId);

        if (!is_dir($dir)) {
            return 0;
        }

        $size = 0;

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $item) {
            if ($item->isFile() && !$item->isLink()) {
                $size += (int) $item->getSize();
            }
        }

        return $size;
    }

    public static function isContentFile(string $path): bool
    {
        static $allowed = null;
        $allowed ??= array_values(array_diff(
            explode(' ', \H5PCore::$defaultContentWhitelist),
            ['swf', 'js', 'css', 'html', 'htm', 'svg', 'xml'],
        ));

        return \in_array(Path::getExtension($path, true), $allowed, true);
    }

    public function getContentFile($file, $contentId): ?string
    {
        try {
            $path = $this->paths->resolve($this->paths->contentDir((int) $contentId), (string) $file);
        } catch (UnsafePathException) {
            return null;
        }

        return is_file($path) ? $path : null;
    }

    public function removeContentFile($file, $contentId): void
    {
        $path = $this->getContentFile($file, $contentId);

        if (null !== $path) {
            $this->filesystem->remove($path);
        }
    }

    public function hasWriteAccess(): bool
    {
        $this->filesystem->mkdir($this->paths->root(), 0o750);

        return is_writable($this->paths->root());
    }

    public function hasPresave($libraryName, $developmentPath = null): bool
    {
        try {
            $path = $this->paths->resolve($this->paths->libraries(), $libraryName.'/presave.js');
        } catch (UnsafePathException) {
            return false;
        }

        return is_file($path);
    }

    /**
     * h5p-editor ruft das mit dem Bibliotheks-Array statt drei Werten auf. Upgrades bieten wir nicht an.
     */
    public function getUpgradeScript($machineName, $majorVersion = null, $minorVersion = null): ?string
    {
        return null;
    }

    /**
     * @param resource $stream
     */
    public function saveFileFromZip($path, $file, $stream): bool
    {
        $base = $this->paths->assertInside($this->paths->tmp(), (string) $path);
        $target = $this->paths->resolve($base, (string) $file);

        $this->filesystem->mkdir(\dirname($target), 0o750);

        $extension = Path::getExtension($target, true);

        if ('svg' === $extension) {
            return $this->writeSanitizedSvg($target, $stream);
        }

        $handle = fopen($target, 'x');

        if (false === $handle) {
            throw new \RuntimeException('Datei konnte nicht angelegt werden.');
        }

        try {
            while (!feof($stream)) {
                $chunk = fread($stream, self::CHUNK);

                if (false === $chunk) {
                    throw new \RuntimeException('Eintrag im Paket ist nicht lesbar.');
                }

                $this->countUnpacked(\strlen($chunk));

                if (\strlen($chunk) !== fwrite($handle, $chunk)) {
                    throw new \RuntimeException('Datei konnte nicht geschrieben werden.');
                }
            }
        } finally {
            fclose($handle);
        }

        return true;
    }

    public function resetUnpackedBytes(): void
    {
        $this->unpackedBytes = 0;
    }

    private function countUnpacked(int $bytes): void
    {
        $this->unpackedBytes += $bytes;

        if ($this->unpackedBytes > $this->maxUnpackedSize) {
            throw new \RuntimeException('Das entpackte Paket ist größer als erlaubt.');
        }
    }

    /**
     * @param resource $stream
     */
    private function writeSanitizedSvg(string $target, $stream): bool
    {
        $remaining = max(0, $this->maxUnpackedSize - $this->unpackedBytes);
        $svg = stream_get_contents($stream, $remaining + 1);

        if (false === $svg) {
            return false;
        }

        $this->countUnpacked(\strlen($svg));

        $sanitizer = new Sanitizer();
        $sanitizer->removeRemoteReferences(true);
        $clean = $sanitizer->sanitize($svg);

        if (false === $clean || '' === $clean) {
            throw new \RuntimeException('SVG-Datei konnte nicht bereinigt werden.');
        }

        $this->filesystem->dumpFile($target, $clean);

        return true;
    }

    private function targetDir(int $contentId): string
    {
        if ($contentId < 0) {
            throw new UnsafePathException('Ungültige Inhalts-ID.');
        }

        return 0 === $contentId ? $this->paths->editorTmp() : $this->paths->contentDir($contentId);
    }

    private function copyLimited(string $source, string $target, int $maxBytes): void
    {
        $in = fopen($source, 'r');

        if (false === $in) {
            throw new \RuntimeException('Hochgeladene Datei ist nicht lesbar.');
        }

        $out = fopen($target, 'x');

        if (false === $out) {
            fclose($in);

            throw new \RuntimeException('Datei konnte nicht angelegt werden.');
        }

        $bytes = 0;

        try {
            while (!feof($in)) {
                $chunk = fread($in, self::CHUNK);

                if (false === $chunk) {
                    throw new \RuntimeException('Hochgeladene Datei ist nicht lesbar.');
                }

                $bytes += \strlen($chunk);

                if ($bytes > $maxBytes) {
                    throw new FileTooLargeException('Die Datei ist größer als erlaubt.');
                }

                if (\strlen($chunk) !== fwrite($out, $chunk)) {
                    throw new \RuntimeException('Datei konnte nicht geschrieben werden.');
                }
            }
        } catch (\Throwable $e) {
            fclose($out);
            $out = null;
            $this->filesystem->remove($target);

            throw $e;
        } finally {
            fclose($in);

            if (null !== $out) {
                fclose($out);
            }
        }
    }

    private function copyTree(string $source, string $dest, bool $contentFilesOnly = false): void
    {
        $this->filesystem->mkdir($dest, 0o750);

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($iterator as $item) {
            if ($item->isLink()) {
                throw new UnsafePathException('Symbolische Links sind in H5P-Paketen nicht erlaubt.');
            }

            $relative = Path::makeRelative($item->getPathname(), $source);

            if (1 === preg_match('#(^|/)[._]#', $relative)) {
                continue;
            }

            $target = $this->paths->resolve($dest, $relative);

            if ($item->isDir()) {
                $this->filesystem->mkdir($target, 0o750);
            } elseif ($contentFilesOnly && !self::isContentFile($target)) {
                continue;
            } else {
                $this->filesystem->copy($item->getPathname(), $target, true);
            }
        }
    }

    /**
     * @param array<string, mixed> $library
     */
    private static function libraryFolderName(array $library): string
    {
        $folder = \H5PCore::libraryToFolderName($library);

        if (1 !== preg_match('/^[A-Za-z0-9._\-]+$/', $folder) || str_starts_with($folder, '.')) {
            throw new UnsafePathException('Ungültiger Bibliotheksname.');
        }

        return $folder;
    }
}
