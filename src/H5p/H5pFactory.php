<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\H5p;

use Kikmedia\ContaoH5pBundle\Storage\StoragePaths;

final class H5pFactory
{
    private \H5PCore|null $core = null;

    public function __construct(
        private readonly ContaoH5pFramework $framework,
        private readonly StoragePaths $paths,
        private readonly H5pUrls $urls,
        private readonly int $maxUnpackedSize,
    ) {
    }

    public function framework(): ContaoH5pFramework
    {
        return $this->framework;
    }

    public function core(): \H5PCore
    {
        if (null === $this->core) {
            $filesBase = $this->urls->hasEmbedHost() ? $this->urls->filesBase() : '';
            $core = new \H5PCore($this->framework, new ContaoFileStorage($this->paths, $this->maxUnpackedSize), $filesBase, 'de', false);
            $core->aggregateAssets = false;
            $core->disableFileCheck = false;
            $this->core = $core;
        }

        return $this->core;
    }

    public function validator(): \H5PValidator
    {
        return new \H5PValidator($this->framework, $this->core());
    }

    public function storage(): \H5PStorage
    {
        return new \H5PStorage($this->framework, $this->core());
    }
}
