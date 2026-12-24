<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Storage;

use Psr\Log\LoggerInterface;

/**
 * Löscht Editor-Uploads, die nie gespeichert wurden. Gespeicherte Inhalte haben eigene Kopien in content/<id>.
 */
final class EditorTmpCleaner
{
    /**
     * Länger als jede Editor-Sitzung und als die Upload-Grenze je Übung (24 h im Cache).
     */
    public const MAX_AGE = 86400;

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

        if (!is_dir($base) || is_link($base)) {
            return 0;
        }

        $cutoff = ($now ?? time()) - self::MAX_AGE;
        $removed = 0;
        $entries = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($entries as $entry) {
            if (!$entry instanceof \SplFileInfo || $entry->isLink()) {
                continue;
            }

            $stat = @lstat($entry->getPathname());

            if (false === $stat || $stat['mtime'] >= $cutoff) {
                continue;
            }

            try {
                $path = $this->paths->assertInside($base, $entry->getPathname());

                if ($entry->isDir()) {
                    @rmdir($path);
                } elseif ($entry->isFile() && @unlink($path)) {
                    ++$removed;
                }
            } catch (\Throwable $e) {
                $this->logger->warning('H5P: Temporäre Editor-Datei konnte nicht gelöscht werden', ['exception' => $e]);
            }
        }

        return $removed;
    }
}
