<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Alert;

use Contao\Config;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Mailer\AvailableTransports;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Warnt per E-Mail, wenn der H5P-Player nicht erreichbar ist. Höchstens eine Mail pro Stunde.
 * Adresse und Absender (Mailer-Transport) stehen in System → Einstellungen.
 * Die Mail enthält keine Daten von Kindern, nur Grund, Seite und Uhrzeit.
 */
class PlayerAlert
{
    public const PAUSE = 3600;

    private const CACHE_KEY = 'contao_h5p_alert_sent';

    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly MailerInterface $mailer,
        private readonly AvailableTransports $transports,
        private readonly CacheItemPoolInterface $cache,
        private readonly LoggerInterface|null $logger = null,
    ) {
    }

    public function recipient(): string|null
    {
        $address = trim((string) $this->setting('h5pAlertEmail'));

        return '' !== $address && false !== filter_var($address, FILTER_VALIDATE_EMAIL) ? $address : null;
    }

    /**
     * @param array<string, string> $details
     *
     * @return bool ob eine Mail verschickt wurde
     */
    public function send(string $reason, array $details = []): bool
    {
        $recipient = $this->recipient();

        if (null === $recipient) {
            return false;
        }

        $item = $this->cache->getItem(self::CACHE_KEY);

        if ($item->isHit()) {
            return false;
        }

        $email = (new Email())
            ->to($recipient)
            ->subject('H5P-Übungen gestört: '.self::line($reason, 80))
            ->text($this->body($reason, $details))
        ;

        $transport = (string) $this->setting('h5pAlertTransport');

        if ('' !== $transport && null !== $this->transports->getTransport($transport)) {
            $email->getHeaders()->addTextHeader('X-Transport', $transport);
        }

        $from = trim((string) $this->setting('adminEmail'));

        if ('' !== $from && false !== filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $email->from(new Address($from, 'H5P-Übungen'));
        }

        // Erst sperren, dann senden: Auch ein Fehlversuch löst nicht sofort die nächste Mail aus.
        $item->set(time());
        $item->expiresAfter(self::PAUSE);
        $this->cache->save($item);

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $e) {
            $this->logger?->error('H5P-Warnmail konnte nicht verschickt werden: '.$e->getMessage());

            return false;
        }

        $this->logger?->info('H5P-Warnmail verschickt: '.self::line($reason, 200));

        return true;
    }

    /**
     * @param array<string, string> $details
     */
    private function body(string $reason, array $details): string
    {
        $lines = [
            'Die H5P-Übungen sind gerade nicht erreichbar.',
            '',
            'Grund: '.self::line($reason, 300),
        ];

        foreach ($details as $label => $value) {
            $lines[] = self::line($label, 40).': '.self::line($value, 300);
        }

        $lines[] = 'Zeit: '.date('d.m.Y H:i');
        $lines[] = '';
        $lines[] = 'Die Kinder sehen statt der Übung den Hinweis „Die Übung ist gerade nicht erreichbar“.';
        $lines[] = 'Weitere Warnungen kommen frühestens in einer Stunde.';

        return implode("\n", $lines)."\n";
    }

    private static function line(string $value, int $max): string
    {
        $value = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value));

        return mb_substr($value, 0, $max);
    }

    private function setting(string $key): mixed
    {
        $this->framework->initialize();

        return $this->framework->getAdapter(Config::class)->get($key);
    }
}
