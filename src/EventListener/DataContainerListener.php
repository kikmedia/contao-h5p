<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\EventListener;

use Contao\CoreBundle\DataContainer\RecordLabel;
use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use Kikmedia\ContaoH5pBundle\H5p\BackendTitle;
use Kikmedia\ContaoH5pBundle\H5p\ContaoFileStorage;
use Kikmedia\ContaoH5pBundle\Repository\H5pRepository;
use Kikmedia\ContaoH5pBundle\Storage\StoragePaths;

final class DataContainerListener
{
    private BackendTitle|null $title = null;

    /**
     * @var array<int, array<string, mixed>|null>
     */
    private array $libraries = [];

    public function __construct(
        private readonly H5pRepository $repository,
        private readonly StoragePaths $paths,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    #[AsCallback(table: 'tl_h5p_content', target: 'list.label.label')]
    public function contentLabel(array $row): object|string
    {
        $label = $this->title()->label((string) ($row['title'] ?? ''));
        $library = $this->library((int) ($row['libraryId'] ?? 0));

        if (null !== $library) {
            $label .= ' <span class="label-info">['.$this->title()->label((string) $library['title']).']</span>';
        }

        return self::html($label);
    }

    /**
     * @param array<string, mixed> $row
     */
    #[AsCallback(table: 'tl_h5p_library', target: 'list.label.label')]
    public function libraryLabel(array $row): object|string
    {
        return self::html(\sprintf(
            '%s <span class="label-info">[%s %d.%d.%d]</span>',
            $this->title()->label((string) ($row['title'] ?? '')),
            $this->title()->label((string) ($row['machineName'] ?? '')),
            (int) ($row['majorVersion'] ?? 0),
            (int) ($row['minorVersion'] ?? 0),
            (int) ($row['patchVersion'] ?? 0),
        ));
    }

    #[AsCallback(table: 'tl_h5p_content', target: 'fields.title.load')]
    public function loadTitle(mixed $value): string
    {
        return $this->title()->fieldValue((string) $value);
    }

    #[AsCallback(table: 'tl_h5p_content', target: 'fields.title.save')]
    public function saveTitle(mixed $value): string
    {
        return $this->title()->storeValue((string) $value);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $record
     *
     * @return array<string, mixed>
     */
    #[AsCallback(table: 'tl_h5p_content', target: 'config.onshow')]
    #[AsCallback(table: 'tl_h5p_library', target: 'config.onshow')]
    public function showTitle(array $data, array $record, DataContainer $dc): array
    {
        foreach ($data[$dc->table][0] ?? [] as $label => $value) {
            if (str_ends_with((string) $label, '<small>title</small>')) {
                $data[$dc->table][0][$label] = $this->title()->value((string) ($record['title'] ?? ''));
            }
        }

        return $data;
    }

    /**
     * @return array<int, string>
     */
    #[AsCallback(table: 'tl_content', target: 'fields.h5pContent.options')]
    public function contentOptions(): array
    {
        return array_map($this->title()->value(...), $this->repository->findPublishedContentOptions());
    }

    /**
     * @param array<string, mixed> $row
     */
    #[AsCallback(table: 'tl_h5p_content', target: 'config.onundo')]
    public function undoContent(string $table, array $row): void
    {
        $this->repository->unpublishContent((int) ($row['id'] ?? 0));
    }

    #[AsCallback(table: 'tl_h5p_content', target: 'config.ondelete')]
    public function deleteContent(DataContainer $dc): void
    {
        $id = (int) $dc->id;

        if ($id <= 0) {
            return;
        }

        $this->repository->deleteContentUsage($id);
        (new ContaoFileStorage($this->paths))->deleteContent(['id' => $id]);
    }

    #[AsCallback(table: 'tl_h5p_library', target: 'config.ondelete')]
    public function deleteLibrary(DataContainer $dc): void
    {
        $library = $this->repository->findLibraryById((int) $dc->id);

        if (null === $library) {
            return;
        }

        $this->repository->deleteLibraryDependencies((int) $library['id']);
        (new ContaoFileStorage($this->paths))->removeLibraryFolder($library);
    }

    /**
     * Contao 6 maskiert Rückgaben des label_callback, außer sie kommen als RecordLabel; Contao 5.7 kennt die Klasse nicht.
     */
    private static function html(string $html): object|string
    {
        return class_exists(RecordLabel::class) ? RecordLabel::fromHtml($html) : $html;
    }

    private function title(): BackendTitle
    {
        return $this->title ??= BackendTitle::forInstalledContao();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function library(int $id): array|null
    {
        if ($id <= 0) {
            return null;
        }

        if (!\array_key_exists($id, $this->libraries)) {
            $this->libraries[$id] = $this->repository->findLibraryById($id);
        }

        return $this->libraries[$id];
    }
}
