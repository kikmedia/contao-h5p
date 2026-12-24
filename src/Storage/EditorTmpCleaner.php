<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Storage;

use Psr\Log\LoggerInterface;
use Symfony\Component\Filesystem\Path;

/**
 * Löscht Editor-Uploads, die nie gespeichert wurden. Gespeicherte Inhalte haben eigene Kopien in content/<id>.
 */
final class EditorTmpCleaner
{
    /**
     * So lange wie die Upload-Grenze je Übung im Cache liegt. Wer einen Editor länger offen lässt,
     * verliert beim Speichern ältere, noch nicht gespeicherte Uploads.
     */
    public const MAX_AGE = 86400;

    /**
     * Höchstens so viele Einträge je Lauf; der Rest folgt beim nächsten Lauf.
     */
    public const MAX_ENTRIES = 5000;

    public function __construct(
        private readonly StoragePaths $paths,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return int Anzahl gelöschter Dateien
     */
    public function purge(int|null $now = null): int
    {
        $base = $this->paths->editorTmp();

        if (is_link($base)) {
            $this->logger->warning('H5P: Der Editor-Ordner ist ein symbolischer Link und wird nicht aufgeräumt.');

            return 0;
        }

        if (!is_dir($base)) {
            return 0;
        }

        $realBase = realpath($base);

        $cutoff = ($now ?? time()) - self::MAX_AGE;
        $removed = 0;
        $failed = 0;
        $seen = 0;
        $entries = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($entries as $entry) {
            if (++$seen > self::MAX_ENTRIES) {
                break;
            }

            if (!$entry instanceof \SplFileInfo || $entry->isLink()) {
                continue;
            }

            $stat = @lstat($entry->getPathname());

            if (false === $stat || $stat['mtime'] >= $cutoff) {
                continue;
            }

            try {
                $path = $this->paths->assertInside($base, $entry->getPathname());
                $parent = realpath(\dirname($path));

                // Kein ausgetauschter Zwischenordner, der nach außen zeigt.
                if (false === $realBase || false === $parent || !Path::isBasePath($realBase, $parent)) {
                    ++$failed;
                    continue;
                }

                if ($entry->isDir()) {
                    @rmdir($path);
                } elseif ($entry->isFile()) {
                    @unlink($path) ? ++$removed : ++$failed;
                }
            } catch (UnsafePathException) {
                ++$failed;
            }
        }

        if ($failed > 0) {
            $this->logger->warning(\sprintf('H5P: %d temporäre Editor-Dateien konnten nicht gelöscht werden.', $failed));
        }

        return $removed;
    }
}
