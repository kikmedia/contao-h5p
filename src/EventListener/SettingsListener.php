<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\EventListener;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\CoreBundle\Mailer\AvailableTransports;
use Kikmedia\ContaoH5pBundle\H5p\EmbedHost;
use Kikmedia\ContaoH5pBundle\Repository\H5pRepository;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;

final class SettingsListener
{
    public function __construct(
        private readonly H5pRepository $repository,
        private readonly RequestStack $requestStack,
        private readonly TranslatorInterface $translator,
        private readonly AvailableTransports $transports,
    ) {
    }

    /**
     * @return array<string, string>
     */
    #[AsCallback(table: 'tl_settings', target: 'fields.h5pAlertTransport.options')]
    public function alertTransportOptions(): array
    {
        return $this->transports->getTransportOptions();
    }

    #[AsCallback(table: 'tl_settings', target: 'fields.h5pEmbedHost.save')]
    public function validateEmbedHost(mixed $value): string
    {
        $host = strtolower(trim((string) $value));

        if ('' === $host) {
            return '';
        }

        if (!EmbedHost::isValid($host)) {
            throw new \RuntimeException($this->translator->trans('tl_settings.h5pEmbedHostInvalid', [], 'contao_tl_settings'));
        }

        $taken = array_map(static fn (array $r): string => strtolower($r['dns']), $this->repository->findRootDomains());
        $current = $this->requestStack->getMainRequest()?->getHost();

        if (null !== $current) {
            $taken[] = strtolower($current);
        }

        if (\in_array($host, $taken, true)) {
            throw new \RuntimeException($this->translator->trans('tl_settings.h5pEmbedHostTaken', [], 'contao_tl_settings'));
        }

        return $host;
    }
}
