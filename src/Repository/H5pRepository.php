<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Repository;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

final class H5pRepository
{
    private const DEPENDENCY_TYPES = ['preloaded', 'dynamic', 'editor'];

    public function __construct(private readonly Connection $connection)
    {
    }

    public function findLibraryId(string $machineName, int|null $majorVersion = null, int|null $minorVersion = null): int|null
    {
        if (null !== $majorVersion && null !== $minorVersion) {
            $id = $this->connection->fetchOne(
                'SELECT id FROM tl_h5p_library WHERE machineName = ? AND majorVersion = ? AND minorVersion = ?',
                [$machineName, $majorVersion, $minorVersion],
            );
        } else {
            $id = $this->connection->fetchOne(
                'SELECT id FROM tl_h5p_library WHERE machineName = ? ORDER BY majorVersion DESC, minorVersion DESC, patchVersion DESC LIMIT 1',
                [$machineName],
            );
        }

        return false === $id ? null : (int) $id;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findLibrary(string $machineName, int $majorVersion, int $minorVersion): array|null
    {
        $row = $this->connection->fetchAssociative(
            'SELECT * FROM tl_h5p_library WHERE machineName = ? AND majorVersion = ? AND minorVersion = ?',
            [$machineName, $majorVersion, $minorVersion],
        );

        return false === $row ? null : $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findLibraryById(int $id): array|null
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM tl_h5p_library WHERE id = ?', [$id]);

        return false === $row ? null : $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findAllLibraries(): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT * FROM tl_h5p_library ORDER BY title, majorVersion, minorVersion',
        );
    }

    /**
     * @return list<array{machineName: string, majorVersion: int, minorVersion: int, dependencyType: string}>
     */
    public function findLibraryDependencies(int $libraryId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT l.machineName, l.majorVersion, l.minorVersion, d.dependencyType
               FROM tl_h5p_library_dependency d
               JOIN tl_h5p_library l ON l.id = d.requiredLibraryId
              WHERE d.libraryId = ?',
            [$libraryId],
        );

        return array_map(static fn (array $r): array => [
            'machineName' => (string) $r['machineName'],
            'majorVersion' => (int) $r['majorVersion'],
            'minorVersion' => (int) $r['minorVersion'],
            'dependencyType' => (string) $r['dependencyType'],
        ], $rows);
    }

    /**
     * @param array<string, mixed> $fields
     */
    public function insertLibrary(array $fields): int
    {
        $this->connection->insert('tl_h5p_library', $fields);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param array<string, mixed> $fields
     */
    public function updateLibrary(int $id, array $fields): void
    {
        $this->connection->update('tl_h5p_library', $fields, ['id' => $id]);
    }

    public function deleteLibraryDependencies(int $libraryId): void
    {
        $this->connection->delete('tl_h5p_library_dependency', ['libraryId' => $libraryId]);
    }

    public function addLibraryDependency(int $libraryId, int $requiredLibraryId, string $type): void
    {
        $this->assertDependencyType($type);

        $exists = $this->connection->fetchOne(
            'SELECT id FROM tl_h5p_library_dependency WHERE libraryId = ? AND requiredLibraryId = ?',
            [$libraryId, $requiredLibraryId],
        );

        if (false !== $exists) {
            return;
        }

        $this->connection->insert('tl_h5p_library_dependency', [
            'libraryId' => $libraryId,
            'requiredLibraryId' => $requiredLibraryId,
            'dependencyType' => $type,
        ]);
    }

    public function deleteLibrary(int $id): void
    {
        $this->connection->delete('tl_h5p_library_dependency', ['libraryId' => $id]);
        $this->connection->delete('tl_h5p_library', ['id' => $id]);
    }

    public function countLibraryUsageByContent(int $libraryId): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(DISTINCT contentId) FROM tl_h5p_content_library WHERE libraryId = ?',
            [$libraryId],
        );
    }

    public function countLibraryUsageByLibraries(int $libraryId): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM tl_h5p_library_dependency WHERE requiredLibraryId = ?',
            [$libraryId],
        );
    }

    /**
     * @return array<int, int> libraryId => Anzahl Inhalte
     */
    /**
     * @return list<array<string, mixed>>
     */
    public function findAddons(): array
    {
        return $this->connection->fetchAllAssociative(
            "SELECT id AS libraryId, machineName, majorVersion, minorVersion, patchVersion, preloadedJs, preloadedCss, addTo
               FROM tl_h5p_library
              WHERE addTo IS NOT NULL AND addTo != ''",
        );
    }

    public function countContentPerLibrary(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT libraryId, COUNT(*) AS cnt FROM tl_h5p_content GROUP BY libraryId',
        );

        $result = [];

        foreach ($rows as $row) {
            $result[(int) $row['libraryId']] = (int) $row['cnt'];
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $fields
     */
    public function insertContent(array $fields): int
    {
        $this->connection->insert('tl_h5p_content', $fields);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param array<string, mixed> $fields
     */
    public function updateContent(int $id, array $fields): void
    {
        $this->connection->update('tl_h5p_content', $fields, ['id' => $id]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findContentWithLibrary(int $id): array|null
    {
        $row = $this->connection->fetchAssociative(
            'SELECT c.*, l.machineName AS libraryName, l.majorVersion AS libraryMajorVersion,
                    l.minorVersion AS libraryMinorVersion, l.embedTypes AS libraryEmbedTypes,
                    l.fullscreen AS libraryFullscreen
               FROM tl_h5p_content c
               JOIN tl_h5p_library l ON l.id = c.libraryId
              WHERE c.id = ?',
            [$id],
        );

        return false === $row ? null : $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findContentDependencies(int $contentId, string|null $type = null): array
    {
        $sql = 'SELECT l.id AS libraryId, l.machineName, l.majorVersion, l.minorVersion, l.patchVersion,
                       l.preloadedJs, l.preloadedCss, cl.dropCss, cl.dependencyType
                  FROM tl_h5p_content_library cl
                  JOIN tl_h5p_library l ON l.id = cl.libraryId
                 WHERE cl.contentId = ?';
        $params = [$contentId];

        if (null !== $type) {
            $this->assertDependencyType($type);
            $sql .= ' AND cl.dependencyType = ?';
            $params[] = $type;
        }

        $sql .= ' ORDER BY cl.weight';

        return $this->connection->fetchAllAssociative($sql, $params);
    }

    public function deleteContentUsage(int $contentId): void
    {
        $this->connection->delete('tl_h5p_content_library', ['contentId' => $contentId]);
    }

    public function addContentUsage(int $contentId, int $libraryId, string $type, int $weight, bool $dropCss): void
    {
        $this->assertDependencyType($type);

        $this->connection->insert('tl_h5p_content_library', [
            'contentId' => $contentId,
            'libraryId' => $libraryId,
            'dependencyType' => $type,
            'weight' => max(0, min($weight, 65535)),
            'dropCss' => $dropCss ? 1 : 0,
        ]);
    }

    /**
     * @param list<int> $libraryIds
     */
    public function clearFilteredParameters(array $libraryIds): void
    {
        if ([] === $libraryIds) {
            return;
        }

        $this->connection->executeStatement(
            'UPDATE tl_h5p_content SET filtered = NULL WHERE libraryId IN (?)',
            [array_map('intval', $libraryIds)],
            [ArrayParameterType::INTEGER],
        );
    }

    public function countUnfiltered(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_h5p_content WHERE filtered IS NULL');
    }

    public function countContent(int $libraryId, int|null $skipContentId = null): int
    {
        if (null === $skipContentId) {
            return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_h5p_content WHERE libraryId = ?', [$libraryId]);
        }

        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM tl_h5p_content WHERE libraryId = ? AND id != ?',
            [$libraryId, $skipContentId],
        );
    }

    public function isSlugAvailable(string $slug): bool
    {
        return false === $this->connection->fetchOne('SELECT id FROM tl_h5p_content WHERE slug = ?', [$slug]);
    }

    public function deleteContent(int $contentId): void
    {
        $this->deleteContentUsage($contentId);
        $this->connection->delete('tl_h5p_content', ['id' => $contentId]);
    }

    /**
     * @return array<int, string>
     */
    public function findPublishedContentOptions(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, title FROM tl_h5p_content WHERE published = 1 ORDER BY title',
        );

        $options = [];

        foreach ($rows as $row) {
            $options[(int) $row['id']] = (string) $row['title'];
        }

        return $options;
    }

    public function countElementsUsingContent(int $contentId): int
    {
        return (int) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM tl_content WHERE type = 'h5p' AND h5pContent = ?",
            [$contentId],
        );
    }

    public function increaseOfflineVersion(int $contentId): void
    {
        $this->connection->executeStatement('UPDATE tl_h5p_content SET offlineVersion = offlineVersion + 1 WHERE id = ?', [$contentId]);
    }

    public function unpublishContent(int $contentId): void
    {
        $this->connection->update('tl_h5p_content', ['published' => 0, 'filtered' => null], ['id' => $contentId]);
    }

    /**
     * @return array{restricted: bool, public: bool}
     */
    public function findContentUsage(int $contentId): array
    {
        $ids = $this->connection->fetchFirstColumn(
            "SELECT id FROM tl_content WHERE type = 'h5p' AND h5pContent = ?",
            [$contentId],
        );

        $restricted = false;
        $public = false;

        foreach ($ids as $id) {
            $context = $this->findElementContext((int) $id);

            if (null === $context || $context['restricted']) {
                $restricted = true;
            } elseif ($context['visible']) {
                $public = true;
            }
        }

        return ['restricted' => $restricted, 'public' => $public];
    }

    /**
     * @return array{element: array<string, mixed>, visible: bool, restricted: bool}|null
     */
    public function findElementContext(int $elementId): array|null
    {
        $element = $this->connection->fetchAssociative(
            "SELECT id, pid, ptable, h5pContent, invisible, start, stop, protected FROM tl_content WHERE id = ? AND type = 'h5p'",
            [$elementId],
        );

        if (false === $element) {
            return null;
        }

        $visible = !$element['invisible'] && self::inPeriod($element);
        $restricted = (bool) $element['protected'];

        if ('tl_article' !== (string) $element['ptable']) {
            return ['element' => $element, 'visible' => $visible, 'restricted' => true];
        }

        $article = $this->connection->fetchAssociative(
            'SELECT pid, published, start, stop, protected FROM tl_article WHERE id = ?',
            [(int) $element['pid']],
        );

        if (false === $article) {
            return ['element' => $element, 'visible' => false, 'restricted' => true];
        }

        $visible = $visible && $article['published'] && self::inPeriod($article);
        $restricted = $restricted || (bool) $article['protected'];

        $pageId = (int) $article['pid'];

        for ($depth = 0; $pageId > 0 && $depth < 64; ++$depth) {
            $page = $this->connection->fetchAssociative(
                'SELECT pid, type, published, start, stop, protected FROM tl_page WHERE id = ?',
                [$pageId],
            );

            if (false === $page) {
                return ['element' => $element, 'visible' => false, 'restricted' => true];
            }

            $visible = $visible && $page['published'] && self::inPeriod($page);
            $restricted = $restricted || (bool) $page['protected'];

            if ('root' === $page['type']) {
                return ['element' => $element, 'visible' => $visible, 'restricted' => $restricted];
            }

            $pageId = (int) $page['pid'];
        }

        return ['element' => $element, 'visible' => false, 'restricted' => true];
    }

    /**
     * @return list<array{dns: string, useSSL: bool}>
     */
    public function findRootDomains(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            "SELECT DISTINCT dns, useSSL FROM tl_page WHERE type = 'root' AND published = 1 AND dns != ''",
        );

        return array_map(static fn (array $r): array => ['dns' => (string) $r['dns'], 'useSSL' => (bool) $r['useSSL']], $rows);
    }

    public function getOption(string $name): string|null
    {
        $value = $this->connection->fetchOne('SELECT value FROM tl_h5p_option WHERE name = ?', [$name]);

        return false === $value || null === $value ? null : (string) $value;
    }

    public function setOption(string $name, string $value): void
    {
        $updated = $this->connection->update('tl_h5p_option', ['value' => $value], ['name' => $name]);

        if (0 === (int) $updated && null === $this->getOption($name)) {
            $this->connection->insert('tl_h5p_option', ['name' => $name, 'value' => $value]);
        }
    }

    /**
     * @template T
     * @param \Closure(): T $callback
     * @return T
     */
    public function transactional(\Closure $callback): mixed
    {
        return $this->connection->transactional($callback);
    }

    private function assertDependencyType(string $type): void
    {
        if (!\in_array($type, self::DEPENDENCY_TYPES, true)) {
            throw new \InvalidArgumentException('Unbekannter Abhängigkeitstyp.');
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function inPeriod(array $row): bool
    {
        $now = time();
        $start = (string) ($row['start'] ?? '');
        $stop = (string) ($row['stop'] ?? '');

        if ('' !== $start && (int) $start > $now) {
            return false;
        }

        return '' === $stop || (int) $stop > $now;
    }
}
