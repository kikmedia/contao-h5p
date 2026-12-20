<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\H5p;

use Composer\InstalledVersions;
use Kikmedia\ContaoH5pBundle\Repository\H5pRepository;
use Kikmedia\ContaoH5pBundle\Storage\StoragePaths;
use Symfony\Bundle\SecurityBundle\Security;

final class ContaoH5pFramework implements \H5PFrameworkInterface
{
    /**
     * @var array{error: list<array{message: string, code: string|null}>, info: list<string>}
     */
    private array $messages = ['error' => [], 'info' => []];

    private string|null $uploadedFolderPath = null;

    private string|null $uploadedPath = null;

    private bool $libraryUpdatesRequested = false;

    public function __construct(
        private readonly H5pRepository $repository,
        private readonly StoragePaths $paths,
        private readonly Security $security,
        private readonly H5pUrls $urls,
    ) {
    }

    public function setUploadPaths(string $folderPath, string $filePath): void
    {
        $this->uploadedFolderPath = $this->paths->assertInside($this->paths->tmp(), $folderPath);
        $this->uploadedPath = $this->paths->assertInside($this->paths->tmp(), $filePath);
    }

    public function requestLibraryUpdates(bool $requested): void
    {
        $this->libraryUpdatesRequested = $requested;
    }

    /**
     * @return array{error: list<array{message: string, code: string|null}>, info: list<string>}
     */
    public function popMessages(): array
    {
        $messages = $this->messages;
        $this->messages = ['error' => [], 'info' => []];

        return $messages;
    }

    public function getPlatformInfo(): array
    {
        return [
            'name' => 'Contao',
            'version' => (string) InstalledVersions::getPrettyVersion('contao/core-bundle'),
            'h5pVersion' => (string) InstalledVersions::getPrettyVersion('h5p/h5p-core'),
        ];
    }

    public function fetchExternalData($url, $data = null, $blocking = true, $stream = null, $fullData = false, $headers = [], $files = [], $method = 'POST'): null
    {
        return null;
    }

    public function setLibraryTutorialUrl($machineName, $tutorialUrl): void
    {
        $url = (string) $tutorialUrl;

        if ('' !== $url && !str_starts_with($url, 'https://')) {
            return;
        }

        $id = $this->repository->findLibraryId((string) $machineName);

        if (null !== $id) {
            $this->repository->updateLibrary($id, ['tutorialUrl' => mb_substr($url, 0, 1023)]);
        }
    }

    public function setErrorMessage($message, $code = null): void
    {
        $this->messages['error'][] = ['message' => (string) $message, 'code' => null === $code ? null : (string) $code];
    }

    public function setInfoMessage($message): void
    {
        $this->messages['info'][] = (string) $message;
    }

    public function getMessages($type): array|null
    {
        if (!isset($this->messages[$type]) || [] === $this->messages[$type]) {
            return null;
        }

        $messages = $this->messages[$type];
        $this->messages[$type] = [];

        return $messages;
    }

    public function t($message, $replacements = []): string
    {
        $pairs = [];

        foreach ((array) $replacements as $key => $value) {
            $pairs[(string) $key] = \is_scalar($value) ? (string) $value : '';
        }

        return strtr((string) $message, $pairs);
    }

    public function getLibraryFileUrl($libraryFolderName, $fileName): string
    {
        return $this->urls->file('libraries/'.$libraryFolderName.'/'.$fileName);
    }

    public function getUploadedH5pFolderPath(): string
    {
        if (null === $this->uploadedFolderPath) {
            throw new \LogicException('Upload-Pfad wurde nicht gesetzt.');
        }

        return $this->uploadedFolderPath;
    }

    public function getUploadedH5pPath(): string
    {
        if (null === $this->uploadedPath) {
            throw new \LogicException('Upload-Datei wurde nicht gesetzt.');
        }

        return $this->uploadedPath;
    }

    public function loadAddons(): array
    {
        return $this->repository->findAddons();
    }

    public function getLibraryConfig($libraries = null): array|null
    {
        return null;
    }

    public function loadLibraries(): array
    {
        $result = [];

        foreach ($this->repository->findAllLibraries() as $row) {
            $library = new \stdClass();
            $library->id = (int) $row['id'];
            $library->name = (string) $row['machineName'];
            $library->machine_name = (string) $row['machineName'];
            $library->title = (string) $row['title'];
            $library->major_version = (int) $row['majorVersion'];
            $library->minor_version = (int) $row['minorVersion'];
            $library->patch_version = (int) $row['patchVersion'];
            $library->runnable = (int) $row['runnable'];
            $library->restricted = (int) $row['restricted'];

            $result[$library->name][] = $library;
        }

        return $result;
    }

    public function getAdminUrl(): string
    {
        return '';
    }

    public function getLibraryId($machineName, $majorVersion = null, $minorVersion = null): int|false
    {
        $id = $this->repository->findLibraryId(
            (string) $machineName,
            null === $majorVersion ? null : (int) $majorVersion,
            null === $minorVersion ? null : (int) $minorVersion,
        );

        return $id ?? false;
    }

    public function getWhitelist($isLibrary, $defaultContentWhitelist, $defaultLibraryWhitelist): string
    {
        $content = array_values(array_diff(explode(' ', (string) $defaultContentWhitelist), ['swf', 'js', 'css', 'html', 'htm', 'svg', 'xml']));

        if (!$isLibrary) {
            return implode(' ', $content);
        }

        $library = array_values(array_intersect(explode(' ', (string) $defaultLibraryWhitelist), ['js', 'css', 'svg', 'xml']));

        return implode(' ', array_merge($content, $library));
    }

    public function isPatchedLibrary($library): bool
    {
        $existing = $this->repository->findLibrary(
            (string) $library['machineName'],
            (int) $library['majorVersion'],
            (int) $library['minorVersion'],
        );

        return null !== $existing && (int) $existing['patchVersion'] < (int) $library['patchVersion'];
    }

    public function isInDevMode(): bool
    {
        return false;
    }

    public function mayUpdateLibraries(): bool
    {
        return $this->libraryUpdatesRequested && $this->security->isGranted('ROLE_ADMIN');
    }

    public function saveLibraryData(&$libraryData, $new = true): void
    {
        $fields = [
            'tstamp' => time(),

            'title' => ContentTitle::encode((string) $libraryData['title']),
            'machineName' => (string) $libraryData['machineName'],
            'majorVersion' => (int) $libraryData['majorVersion'],
            'minorVersion' => (int) $libraryData['minorVersion'],
            'patchVersion' => (int) $libraryData['patchVersion'],
            'runnable' => (int) (bool) $libraryData['runnable'],
            'fullscreen' => (int) (bool) ($libraryData['fullscreen'] ?? false),
            'embedTypes' => isset($libraryData['embedTypes']) ? implode(', ', (array) $libraryData['embedTypes']) : '',
            'preloadedJs' => self::pathList($libraryData['preloadedJs'] ?? []),
            'preloadedCss' => self::pathList($libraryData['preloadedCss'] ?? []),
            'dropLibraryCss' => isset($libraryData['dropLibraryCss'])
                ? implode(', ', array_map(static fn (array $l): string => (string) $l['machineName'], (array) $libraryData['dropLibraryCss']))
                : '',
            'semantics' => (string) ($libraryData['semantics'] ?? ''),
            'hasIcon' => (int) (bool) ($libraryData['hasIcon'] ?? false),
            'addTo' => isset($libraryData['addTo']) ? json_encode($libraryData['addTo'], JSON_THROW_ON_ERROR) : null,
            'metadataSettings' => isset($libraryData['metadataSettings']) ? (string) $libraryData['metadataSettings'] : null,
        ];

        if ($new) {
            $libraryData['libraryId'] = $this->repository->insertLibrary($fields);
        } else {
            $this->repository->updateLibrary((int) $libraryData['libraryId'], $fields);
        }
    }

    public function insertContent($content, $contentMainId = null): int
    {
        $user = $this->security->getUser();
        $now = time();

        return $this->repository->insertContent([
            'tstamp' => $now,
            'createdAt' => $now,
            'author' => \is_object($user) && property_exists($user, 'id') ? (int) $user->id : 0,
            'title' => self::title($content),
            'libraryId' => (int) $content['library']['libraryId'],
            'parameters' => (string) $content['params'],
            'filtered' => null,
            'metadata' => json_encode($content['metadata'] ?? new \stdClass(), JSON_THROW_ON_ERROR),
            'embedType' => 'iframe',
            'language' => mb_substr((string) ($content['language'] ?? ''), 0, 32),
            'published' => 0,
        ]);
    }

    public function updateContent($content, $contentMainId = null): void
    {
        $this->repository->updateContent((int) $content['id'], [
            'tstamp' => time(),
            'title' => self::title($content),
            'libraryId' => (int) $content['library']['libraryId'],
            'parameters' => (string) $content['params'],
            'filtered' => null,
            'metadata' => json_encode($content['metadata'] ?? new \stdClass(), JSON_THROW_ON_ERROR),
        ]);
    }

    public function resetContentUserData($contentId): void
    {
    }

    public function saveLibraryDependencies($libraryId, $dependencies, $dependency_type): void
    {
        foreach ((array) $dependencies as $dependency) {
            $requiredId = $this->repository->findLibraryId(
                (string) $dependency['machineName'],
                (int) $dependency['majorVersion'],
                (int) $dependency['minorVersion'],
            );

            if (null === $requiredId) {
                throw new \RuntimeException('Abhängige Bibliothek fehlt.');
            }

            $this->repository->addLibraryDependency((int) $libraryId, $requiredId, (string) $dependency_type);
        }
    }

    public function copyLibraryUsage($contentId, $copyFromId, $contentMainId = null): void
    {
        foreach ($this->repository->findContentDependencies((int) $copyFromId) as $row) {
            $this->repository->addContentUsage(
                (int) $contentId,
                (int) $row['libraryId'],
                (string) $row['dependencyType'],
                0,
                (bool) $row['dropCss'],
            );
        }
    }

    public function deleteContentData($contentId): void
    {
        $this->repository->deleteContent((int) $contentId);
    }

    public function deleteLibraryUsage($contentId): void
    {
        $this->repository->deleteContentUsage((int) $contentId);
    }

    public function saveLibraryUsage($contentId, $librariesInUse): void
    {
        $dropCss = [];

        foreach ((array) $librariesInUse as $dependency) {
            if (!empty($dependency['library']['dropLibraryCss'])) {
                $dropCss = array_merge($dropCss, array_map('trim', explode(',', (string) $dependency['library']['dropLibraryCss'])));
            }
        }

        foreach ((array) $librariesInUse as $dependency) {
            $this->repository->addContentUsage(
                (int) $contentId,
                (int) $dependency['library']['libraryId'],
                (string) $dependency['type'],
                (int) ($dependency['weight'] ?? 0),
                \in_array($dependency['library']['machineName'], $dropCss, true),
            );
        }
    }

    public function getLibraryUsage($libraryId, $skipContent = false): array
    {
        return [
            'content' => $skipContent ? -1 : $this->repository->countLibraryUsageByContent((int) $libraryId),
            'libraries' => $this->repository->countLibraryUsageByLibraries((int) $libraryId),
        ];
    }

    public function loadLibrary($machineName, $majorVersion, $minorVersion): array|false
    {
        $row = $this->repository->findLibrary((string) $machineName, (int) $majorVersion, (int) $minorVersion);

        if (null === $row) {
            return false;
        }

        $library = [
            'libraryId' => (int) $row['id'],
            'title' => (string) $row['title'],
            'machineName' => (string) $row['machineName'],
            'majorVersion' => (int) $row['majorVersion'],
            'minorVersion' => (int) $row['minorVersion'],
            'patchVersion' => (int) $row['patchVersion'],
            'runnable' => (int) $row['runnable'],
            'fullscreen' => (int) $row['fullscreen'],
            'embedTypes' => (string) $row['embedTypes'],
            'preloadedJs' => (string) $row['preloadedJs'],
            'preloadedCss' => (string) $row['preloadedCss'],
            'dropLibraryCss' => (string) $row['dropLibraryCss'],
            'semantics' => (string) $row['semantics'],
        ];

        foreach ($this->repository->findLibraryDependencies((int) $row['id']) as $dependency) {
            $library[$dependency['dependencyType'].'Dependencies'][] = [
                'machineName' => $dependency['machineName'],
                'majorVersion' => $dependency['majorVersion'],
                'minorVersion' => $dependency['minorVersion'],
            ];
        }

        return $library;
    }

    public function loadLibrarySemantics($machineName, $majorVersion, $minorVersion): string|null
    {
        $row = $this->repository->findLibrary((string) $machineName, (int) $majorVersion, (int) $minorVersion);

        return null === $row || '' === (string) $row['semantics'] ? null : (string) $row['semantics'];
    }

    public function alterLibrarySemantics(&$semantics, $machineName, $majorVersion, $minorVersion): void
    {
    }

    public function deleteLibraryDependencies($libraryId): void
    {
        $this->repository->deleteLibraryDependencies((int) $libraryId);
    }

    public function lockDependencyStorage(): void
    {
    }

    public function unlockDependencyStorage(): void
    {
    }

    public function deleteLibrary($library): void
    {
        $id = (int) (\is_object($library) ? $library->id : $library['id']);
        $row = $this->repository->findLibraryById($id);

        if (null === $row) {
            return;
        }

        (new ContaoFileStorage($this->paths))->removeLibraryFolder([
            'machineName' => $row['machineName'],
            'majorVersion' => $row['majorVersion'],
            'minorVersion' => $row['minorVersion'],
        ]);

        $this->repository->deleteLibrary($id);
    }

    public function loadContent($id): array|null
    {
        $row = $this->repository->findContentWithLibrary((int) $id);

        if (null === $row) {
            return null;
        }

        $metadata = json_decode((string) ($row['metadata'] ?: '{}'), true, 64, JSON_THROW_ON_ERROR);

        return [
            'id' => (int) $row['id'],
            'contentId' => (int) $row['id'],
            'title' => (string) $row['title'],
            'params' => (string) $row['parameters'],
            'filtered' => (string) ($row['filtered'] ?? ''),
            'slug' => (string) $row['slug'],
            'embedType' => (string) $row['embedType'],
            'disable' => 0,
            'language' => (string) $row['language'],
            'metadata' => \is_array($metadata) ? $metadata : [],
            'libraryId' => (int) $row['libraryId'],
            'libraryName' => (string) $row['libraryName'],
            'libraryMajorVersion' => (int) $row['libraryMajorVersion'],
            'libraryMinorVersion' => (int) $row['libraryMinorVersion'],
            'libraryEmbedTypes' => (string) $row['libraryEmbedTypes'],
            'libraryFullscreen' => (int) $row['libraryFullscreen'],
        ];
    }

    public function loadContentDependencies($id, $type = null): array
    {
        return array_map(static fn (array $r): array => [
            'libraryId' => (int) $r['libraryId'],
            'machineName' => (string) $r['machineName'],
            'majorVersion' => (int) $r['majorVersion'],
            'minorVersion' => (int) $r['minorVersion'],
            'patchVersion' => (int) $r['patchVersion'],
            'preloadedJs' => (string) $r['preloadedJs'],
            'preloadedCss' => (string) $r['preloadedCss'],
            'dropCss' => (int) $r['dropCss'],
        ], $this->repository->findContentDependencies((int) $id, null === $type ? null : (string) $type));
    }

    public function getOption($name, $default = null): mixed
    {
        $value = $this->repository->getOption((string) $name);

        if (null === $value) {
            return $default;
        }

        return json_decode($value, true, 32, JSON_THROW_ON_ERROR);
    }

    public function setOption($name, $value): void
    {
        $this->repository->setOption((string) $name, json_encode($value, JSON_THROW_ON_ERROR));
    }

    public function updateContentFields($id, $fields): void
    {
        $allowed = array_intersect_key((array) $fields, ['filtered' => true, 'slug' => true]);

        if (isset($allowed['slug'])) {
            $allowed['slug'] = mb_substr((string) $allowed['slug'], 0, 127);
        }

        if ([] !== $allowed) {
            $this->repository->updateContent((int) $id, $allowed);
        }
    }

    public function clearFilteredParameters($library_ids): void
    {
        $this->repository->clearFilteredParameters(array_values(array_map('intval', (array) $library_ids)));
    }

    public function getNumNotFiltered(): int
    {
        return $this->repository->countUnfiltered();
    }

    public function getNumContent($libraryId, $skip = null): int
    {
        return $this->repository->countContent((int) $libraryId, null === $skip ? null : (int) $skip);
    }

    public function isContentSlugAvailable($slug): bool
    {
        return $this->repository->isSlugAvailable((string) $slug);
    }

    public function getLibraryStats($type): array
    {
        return [];
    }

    public function getNumAuthors(): int
    {
        return 0;
    }

    public function saveCachedAssets($key, $libraries): void
    {
    }

    public function deleteCachedAssets($library_id): array
    {
        return [];
    }

    public function getLibraryContentCount(): array
    {
        $counts = $this->repository->countContentPerLibrary();
        $result = [];

        foreach ($this->repository->findAllLibraries() as $row) {
            $count = $counts[(int) $row['id']] ?? 0;

            if ($count > 0) {
                $result[$row['machineName'].' '.$row['majorVersion'].'.'.$row['minorVersion']] = $count;
            }
        }

        return $result;
    }

    public function afterExportCreated($content, $filename): void
    {
    }

    public function hasPermission($permission, $id = null): bool
    {
        return \H5PPermission::UPDATE_LIBRARIES === $permission && $this->mayUpdateLibraries();
    }

    public function replaceContentTypeCache($contentTypeCache): void
    {
    }

    public function libraryHasUpgrade($library): bool
    {
        return false;
    }

    public function replaceContentHubMetadataCache($metadata, $lang): void
    {
    }

    public function getContentHubMetadataCache($lang = 'en'): string
    {
        return '';
    }

    public function getContentHubMetadataChecked($lang = 'en'): string|null
    {
        return null;
    }

    public function setContentHubMetadataChecked($time, $lang = 'en'): bool
    {
        return true;
    }

    public function resetHubOrganizationData(): void
    {
    }

    /**
     * @param mixed $paths
     */
    private static function pathList($paths): string
    {
        $result = [];

        foreach ((array) $paths as $entry) {
            $path = \is_array($entry) ? (string) ($entry['path'] ?? '') : (string) $entry;

            if ('' !== $path && !str_contains($path, '..') && !str_starts_with($path, '/') && !str_contains($path, '://')) {
                $result[] = $path;
            }
        }

        return implode(', ', $result);
    }

    /**
     * @param array<string, mixed> $content
     */
    private static function title(array $content): string
    {
        $title = (string) ($content['title'] ?? $content['metadata']['title'] ?? '');

        return ContentTitle::encode('' === trim($title) ? 'H5P-Inhalt' : $title);
    }
}
