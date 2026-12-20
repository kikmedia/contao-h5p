<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Package;

use Kikmedia\ContaoH5pBundle\H5p\ContaoFileStorage;
use Kikmedia\ContaoH5pBundle\H5p\ContentFilter;
use Kikmedia\ContaoH5pBundle\H5p\ContentValidator;
use Kikmedia\ContaoH5pBundle\H5p\H5pFactory;
use Kikmedia\ContaoH5pBundle\Storage\StoragePaths;
use Psr\Log\LoggerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Filesystem\Path;

final class PackageImporter
{
    private const METADATA_KEYS = [
        'title', 'a11yTitle', 'authors', 'changes', 'source', 'license', 'licenseVersion',
        'licenseExtras', 'authorComments', 'yearFrom', 'yearTo', 'defaultLanguage',
    ];

    private const ALLOWED_MIME_TYPES = ['application/zip', 'application/x-zip-compressed', 'application/octet-stream'];

    public function __construct(
        private readonly H5pFactory $factory,
        private readonly ContentFilter $filter,
        private readonly PackageInspector $inspector,
        private readonly StoragePaths $paths,
        private readonly LoggerInterface $logger,
        private readonly int $maxPackageSize,
    ) {
    }

    /**
     * @param bool $installLibraries Nur wirksam für Admins; das prüft ContaoH5pFramework::mayUpdateLibraries()
     * @param bool $librariesOnly    Nur Bibliotheken einspielen, keinen Inhalt anlegen
     */
    public function import(UploadedFile $upload, string $title, bool $installLibraries, bool $librariesOnly): ImportResult
    {
        $fileErrors = $this->checkUpload($upload);

        if ([] !== $fileErrors) {
            return new ImportResult(false, errors: $fileErrors);
        }

        $filesystem = new Filesystem();
        $framework = $this->factory->framework();
        $fileStorage = $this->factory->core()->fs;

        if ($fileStorage instanceof ContaoFileStorage) {
            $fileStorage->resetUnpackedBytes();
        }

        $folder = $fileStorage->getTmpPath();
        $file = $folder.'.h5p';

        try {
            $upload->move(\dirname($file), basename($file));

            $inspection = $this->inspector->inspect($file);

            if ([] !== $inspection) {
                return new ImportResult(false, errors: $inspection);
            }

            $framework->setUploadPaths($folder, $file);
            $framework->requestLibraryUpdates($installLibraries || $librariesOnly);

            // H5PCore speichert die Antwort statisch, deshalb je Import setzen und zurücksetzen.
            $this->factory->core()->mayUpdateLibraries($framework->mayUpdateLibraries());

            $validator = $this->factory->validator();

            if (!$validator->isValidPackage($librariesOnly, false)) {
                $messages = $framework->popMessages();

                return new ImportResult(
                    false,
                    errors: array_map(static fn (array $m): string => $m['message'], $messages['error']) ?: ['Das Paket ist ungültig.'],
                    infos: $messages['info'],
                );
            }

            $core = $this->factory->core();
            $storage = $this->factory->storage();

            if ($librariesOnly) {
                $storage->savePackage(null, null, true);
                $messages = $framework->popMessages();

                return new ImportResult([] === $messages['error'], errors: self::texts($messages['error']), infos: $messages['info']);
            }

            $metadata = array_intersect_key((array) $core->mainJsonData, array_flip(self::METADATA_KEYS));

            $metadata = (new ContentValidator($framework, $core))->validateMetadata($metadata);
            $title = trim($title);

            $storage->savePackage([
                'title' => '' !== $title ? $title : (string) ($metadata['title'] ?? ''),
                'metadata' => $metadata,
                'language' => (string) ($core->mainJsonData['language'] ?? ''),
            ]);

            $contentId = (int) $storage->contentId;
            $content = $core->loadContent($contentId);

            if (null === $content || null === $this->filter->filter($content)) {
                $storage->deletePackage(['id' => $contentId, 'slug' => (string) ($content['slug'] ?? '')]);
                $framework->setErrorMessage('Die Inhaltsparameter konnten nicht gegen die Bibliothek geprüft werden.');
                $contentId = 0;
            }

            $messages = $framework->popMessages();

            return new ImportResult([] === $messages['error'], $contentId, self::texts($messages['error']), $messages['info']);
        } catch (\Throwable $e) {
            $this->logger->error('H5P-Import fehlgeschlagen: '.$e->getMessage(), ['exception' => $e]);

            return new ImportResult(false, errors: ['Das Paket konnte nicht verarbeitet werden. Details stehen im Systemlog.']);
        } finally {
            $this->factory->core()->mayUpdateLibraries(false);
            $framework->requestLibraryUpdates(false);
            $filesystem->remove([$folder, $file]);
        }
    }

    /**
     * @return list<string>
     */
    private function checkUpload(UploadedFile $upload): array
    {
        if (!$upload->isValid()) {
            return ['Die Datei wurde nicht vollständig hochgeladen.'];
        }

        if ((int) $upload->getSize() > $this->maxPackageSize) {
            return [\sprintf('Die Datei ist größer als %d MB.', intdiv($this->maxPackageSize, 1024 * 1024))];
        }

        if ('h5p' !== Path::getExtension($upload->getClientOriginalName(), true)) {
            return ['Erlaubt sind nur Dateien mit der Endung .h5p.'];
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($upload->getPathname());

        if (false === $mime || !\in_array($mime, self::ALLOWED_MIME_TYPES, true)) {
            return ['Die Datei ist kein ZIP-basiertes H5P-Paket.'];
        }

        return [];
    }

    /**
     * @param list<array{message: string, code: string|null}> $messages
     * @return list<string>
     */
    private static function texts(array $messages): array
    {
        return array_map(static fn (array $m): string => $m['message'], $messages);
    }
}
