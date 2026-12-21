<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Cron;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCronJob;
use Kikmedia\ContaoH5pBundle\Alert\PlayerAlert;
use Kikmedia\ContaoH5pBundle\H5p\EmbedHost;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Prüft stündlich, ob die H5P-Subdomain antwortet, und warnt sonst per Mail.
 * Abgerufen wird nur die eigene, in den Einstellungen geprüfte Subdomain.
 */
#[AsCronJob('hourly')]
final class PlayerHealthCron
{
    public function __construct(
        private readonly EmbedHost $embedHost,
        private readonly PlayerAlert $alert,
        private readonly HttpClientInterface $httpClient,
    ) {
    }

    public function __invoke(): void
    {
        $host = $this->embedHost->get();

        if (null === $host || null === $this->alert->recipient()) {
            return;
        }

        $url = 'https://'.$host.'/_h5p/sw.js';

        try {
            $response = $this->httpClient->request('GET', $url, [
                'timeout' => 10,
                'max_duration' => 20,
                'max_redirects' => 0,
                'headers' => ['Range' => 'bytes=0-1023'],
            ]);
            $status = $response->getStatusCode();
            $type = (string) ($response->getHeaders(false)['content-type'][0] ?? '');
        } catch (ExceptionInterface $e) {
            $this->alert->send('Die H5P-Subdomain antwortet nicht.', ['Prüfung' => $url, 'Fehler' => $e->getMessage()]);

            return;
        }

        if (($status < 200 || $status >= 300) || !str_contains($type, 'javascript')) {
            $this->alert->send('Die H5P-Subdomain liefert einen Fehler.', ['Prüfung' => $url, 'Antwort' => (string) $status]);
        }
    }
}
