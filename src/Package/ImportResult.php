<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Package;

final class ImportResult
{
    /**
     * @param list<string> $errors
     * @param list<string> $infos
     */
    public function __construct(
        public readonly bool $success,
        public readonly int|null $contentId = null,
        public readonly array $errors = [],
        public readonly array $infos = [],
    ) {
    }
}
