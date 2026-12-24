<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Cron;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCronJob;
use Kikmedia\ContaoH5pBundle\Storage\EditorTmpCleaner;
use Psr\Log\LoggerInterface;

#[AsCronJob('hourly')]
final class EditorTmpCron
{
    public function __construct(
        private readonly EditorTmpCleaner $cleaner,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(): void
    {
        try {
            $removed = $this->cleaner->purge();
        } catch (\Throwable $e) {
            $this->logger->error('H5P: Aufräumen der Editor-Uploads fehlgeschlagen', ['exception' => $e]);

            return;
        }

        if ($removed > 0) {
            $this->logger->info(\sprintf('H5P: %d nicht gespeicherte Editor-Uploads gelöscht', $removed));
        }
    }
}
