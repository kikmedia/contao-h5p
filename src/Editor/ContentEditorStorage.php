<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Editor;

use Kikmedia\ContaoH5pBundle\Event\ContentSavedEvent;
use Kikmedia\ContaoH5pBundle\H5p\ContaoFileStorage;
use Kikmedia\ContaoH5pBundle\H5p\ContentFilter;
use Kikmedia\ContaoH5pBundle\H5p\ContentTitle;
use Kikmedia\ContaoH5pBundle\H5p\ContentValidator;
use Kikmedia\ContaoH5pBundle\H5p\H5pFactory;
use Kikmedia\ContaoH5pBundle\Repository\H5pRepository;
use Kikmedia\ContaoH5pBundle\Storage\StoragePaths;
use Kikmedia\ContaoH5pBundle\Storage\UnsafePathException;
use Psr\EventDispatcher\EventDispatcherInterface;

final class ContentEditorStorage implements EditorStorageInterface
{
    public const MAX_PARAMETERS_LENGTH = 8 * 1024 * 1024;

    private const LIBRARY_PATTERN = '/^([A-Za-z0-9_\-]+(?:\.[A-Za-z0-9_\-]+)*) (\d{1,5})\.(\d{1,5})$/';

    private const LANGUAGE_PATTERN = '/^[A-Za-z]{2,8}(?:-[A-Za-z0-9]{1,8})*$/';

    public function __construct(
        private readonly H5pFactory $factory,
        private readonly ContentFilter $filter,
        private readonly H5pRepository $repository,
        private readonly StoragePaths $paths,
        private readonly EventDispatcherInterface $dispatcher,
    ) {
    }

    public function saveContent(int|null $contentId, string $library, string $parameters, array $metadata, string $title): int
    {
        $libraryRow = $this->runnableLibrary($library);

        if (null !== $contentId && null === $this->repository->findContentWithLibrary($contentId)) {
            throw new InvalidContentException('Der Inhalt existiert nicht.');
        }

        $framework = $this->factory->framework();
        $core = $this->factory->core();
        $validator = new ContentValidator($framework, $core);

        $params = $this->validateParameters($validator, $library, $parameters);
        $metadata = self::cleanLanguage($validator->validateMetadata($metadata));
        $framework->popMessages();

        $id = $this->repository->transactional(function () use ($contentId, $libraryRow, $params, $metadata, $title, $framework, $core): int {
            $content = [
                'library' => $libraryRow,
                'params' => $params,
                'metadata' => $metadata,
                'title' => trim($title),
                'language' => (string) ($metadata['defaultLanguage'] ?? ''),
            ];

            if (null === $contentId) {
                $id = $framework->insertContent($content);
            } else {
                $id = $contentId;
                $framework->updateContent(['id' => $id] + $content);
            }

            /** @var array<string, mixed>|null $loaded */
            $loaded = $core->loadContent($id);

            if (null === $loaded || null === $this->filter->filter($loaded)) {
                throw new InvalidContentException('Die Inhaltsparameter konnten nicht geprüft werden.');
            }

            return $id;
        });

        $framework->popMessages();
        $this->dispatcher->dispatch(new ContentSavedEvent($id, null === $contentId));

        return $id;
    }

    public function loadContent(int $contentId): array|null
    {
        $content = $this->factory->core()->loadContent($contentId);

        if (null === $content) {
            return null;
        }

        return [
            'id' => (int) $content['id'],
            'library' => \H5PCore::libraryToString($content['library']),
            'parameters' => (string) $content['params'],
            'metadata' => self::cleanLanguage((array) $content['metadata']),
            'title' => ContentTitle::decode((string) $content['title']),
        ];
    }

    public function deleteContent(int $contentId): void
    {
        if ($this->repository->countElementsUsingContent($contentId) > 0) {
            throw new InvalidContentException('Der Inhalt wird noch in Elementen verwendet.');
        }

        $this->repository->deleteContent($contentId);
        (new ContaoFileStorage($this->paths))->deleteContent(['id' => $contentId]);
    }

    public function loadSemantics(string $machineName, int $majorVersion, int $minorVersion): string|null
    {
        return $this->factory->framework()->loadLibrarySemantics($machineName, $majorVersion, $minorVersion);
    }

    public function loadLibraries(): array
    {
        $latest = [];

        foreach ($this->repository->findAllLibraries() as $row) {
            if (!$row['runnable']) {
                continue;
            }

            $name = (string) $row['machineName'];
            $current = $latest[$name] ?? null;

            if (null === $current || [(int) $row['majorVersion'], (int) $row['minorVersion'], (int) $row['patchVersion']] > [$current['majorVersion'], $current['minorVersion'], $current['patchVersion']]) {
                $latest[$name] = self::describeLibrary($row);
            }
        }

        ksort($latest);

        return array_values($latest);
    }

    public function loadLibrary(string $machineName, int $majorVersion, int $minorVersion): array|null
    {
        $row = $this->repository->findLibrary($machineName, $majorVersion, $minorVersion);

        return null === $row ? null : self::describeLibrary($row);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{machineName: string, majorVersion: int, minorVersion: int, patchVersion: int, title: string, restricted: bool, metadataSettings: string|null, tutorialUrl: string}
     */
    private static function describeLibrary(array $row): array
    {
        return [
            'machineName' => (string) $row['machineName'],
            'majorVersion' => (int) $row['majorVersion'],
            'minorVersion' => (int) $row['minorVersion'],
            'patchVersion' => (int) $row['patchVersion'],
            'title' => ContentTitle::decode((string) $row['title']),
            'restricted' => (bool) $row['restricted'],
            'metadataSettings' => null === $row['metadataSettings'] ? null : (string) $row['metadataSettings'],
            'tutorialUrl' => (string) ($row['tutorialUrl'] ?? ''),
        ];
    }

    public function loadLanguage(string $machineName, int $majorVersion, int $minorVersion, string $language): string|null
    {
        if (1 !== preg_match(self::LANGUAGE_PATTERN, $language)) {
            return null;
        }

        $dir = $this->languageDir($machineName, $majorVersion, $minorVersion);
        $file = null === $dir ? null : $dir.'/'.$language.'.json';

        if (null === $file || !is_file($file) || is_link($file)) {
            return null;
        }

        $json = file_get_contents($file);

        return false === $json ? null : $json;
    }

    public function loadLanguages(string $machineName, int $majorVersion, int $minorVersion): array
    {
        $dir = $this->languageDir($machineName, $majorVersion, $minorVersion);

        if (null === $dir || !is_dir($dir)) {
            return [];
        }

        $languages = [];

        foreach (new \DirectoryIterator($dir) as $item) {
            $code = $item->getBasename('.json');

            if ($item->isFile() && 'json' === $item->getExtension() && 1 === preg_match(self::LANGUAGE_PATTERN, $code)) {
                $languages[] = $code;
            }
        }

        sort($languages);

        return $languages;
    }

    /**
     * @return array<string, mixed>
     */
    private function runnableLibrary(string $library): array
    {
        if (1 !== preg_match(self::LIBRARY_PATTERN, $library, $m)) {
            throw new InvalidContentException('Ungültiger Bibliotheksname.');
        }

        $row = $this->factory->framework()->loadLibrary($m[1], (int) $m[2], (int) $m[3]);

        if (false === $row || !$row['runnable']) {
            throw new InvalidContentException('Die Bibliothek ist nicht installiert.');
        }

        return $row;
    }

    private function validateParameters(ContentValidator $validator, string $library, string $parameters): string
    {
        if (\strlen($parameters) > self::MAX_PARAMETERS_LENGTH) {
            throw new InvalidContentException('Die Inhaltsparameter sind zu groß.');
        }

        try {
            $decoded = json_decode($parameters, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new InvalidContentException('Die Inhaltsparameter sind kein gültiges JSON.');
        }

        if (!$decoded instanceof \stdClass) {
            throw new InvalidContentException('Die Inhaltsparameter sind kein Objekt.');
        }

        $value = (object) ['library' => $library, 'params' => $decoded];
        $validator->validateLibrary($value, (object) ['options' => [$library]]);

        if (!\is_object($value) || !isset($value->params) || !\is_object($value->params)) {
            throw new InvalidContentException('Die Inhaltsparameter passen nicht zur Bibliothek.');
        }

        return json_encode($value->params, JSON_THROW_ON_ERROR);
    }

    private function languageDir(string $machineName, int $majorVersion, int $minorVersion): string|null
    {
        if (1 !== preg_match(self::LIBRARY_PATTERN, $machineName.' '.$majorVersion.'.'.$minorVersion)) {
            return null;
        }

        try {
            return $this->paths->resolve($this->paths->libraries(), $machineName.'-'.$majorVersion.'.'.$minorVersion.'/language');
        } catch (UnsafePathException) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $metadata
     * @return array<string, mixed>
     */
    private static function cleanLanguage(array $metadata): array
    {
        if (isset($metadata['defaultLanguage']) && (!\is_string($metadata['defaultLanguage']) || 1 !== preg_match(self::LANGUAGE_PATTERN, $metadata['defaultLanguage']))) {
            unset($metadata['defaultLanguage']);
        }

        return $metadata;
    }
}
