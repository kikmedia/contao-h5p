<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Editor;

interface EditorStorageInterface
{
    /**
     * @param array<string, mixed> $metadata
     * @return int ID des Inhalts in tl_h5p_content
     */
    public function saveContent(int|null $contentId, string $library, string $parameters, array $metadata, string $title): int;

    public function loadSemantics(string $machineName, int $majorVersion, int $minorVersion): string|null;
}
