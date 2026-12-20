<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\EventListener;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use Kikmedia\ContaoH5pBundle\H5p\ContaoFileStorage;
use Kikmedia\ContaoH5pBundle\Repository\H5pRepository;
use Kikmedia\ContaoH5pBundle\Storage\StoragePaths;

final class DataContainerListener
{
    public function __construct(
        private readonly H5pRepository $repository,
        private readonly StoragePaths $paths,
    ) {
    }

    /**
     * @return array<int, string>
     */
    #[AsCallback(table: 'tl_content', target: 'fields.h5pContent.options')]
    public function contentOptions(): array
    {
        return array_map(
            static fn (string $title): string => htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false),
            $this->repository->findPublishedContentOptions(),
        );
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
}
