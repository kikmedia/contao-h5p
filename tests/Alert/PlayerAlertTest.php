<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Tests\Alert;

use Contao\Config;
use Contao\CoreBundle\Framework\Adapter;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Mailer\AvailableTransports;
use Contao\CoreBundle\Mailer\TransportConfig;
use Kikmedia\ContaoH5pBundle\Alert\PlayerAlert;
use Kikmedia\ContaoH5pBundle\Cron\PlayerHealthCron;
use Kikmedia\ContaoH5pBundle\H5p\EmbedHost;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

final class PlayerAlertTest extends TestCase
{
    /**
     * @var list<Email>
     */
    private array $sent = [];

    private bool $failing = false;

    public function testSendsOneMailPerHour(): void
    {
        $alert = $this->alert(['h5pAlertEmail' => 'team@example.org', 'adminEmail' => 'admin@example.org']);

        $this->assertTrue($alert->send('Die H5P-Subdomain antwortet nicht.', ['Seite' => "https://www.example.org/a\r\nBcc: x@evil.test"]));
        $this->assertFalse($alert->send('Noch einmal'));
        $this->assertCount(1, $this->sent);

        $email = $this->sent[0];
        $this->assertSame('team@example.org', $email->getTo()[0]->getAddress());
        $this->assertSame('admin@example.org', $email->getFrom()[0]->getAddress());
        $this->assertStringStartsWith('H5P-Übungen gestört: ', (string) $email->getSubject());
        $this->assertStringContainsString('Seite: https://www.example.org/a Bcc: x@evil.test', (string) $email->getTextBody());
        $this->assertEmpty($email->getBcc());
        $this->assertFalse($email->getHeaders()->has('X-Transport'));
    }

    public function testSendsToSeveralAddressesOnePerLine(): void
    {
        $this->alert(['h5pAlertEmail' => serialize(['team@example.org', ' leitung@example.org ', '', 'Team@example.org'])])->send('Fehler');

        $this->assertSame(['team@example.org', 'leitung@example.org'], array_map(static fn ($a) => $a->getAddress(), $this->sent[0]->getTo()));
    }

    public function testParsesRecipients(): void
    {
        $this->assertSame(
            ['valid' => ['a@example.org', 'b@example.org'], 'invalid' => ['kaputt', 'x@y@z']],
            PlayerAlert::parseRecipients("a@example.org\nkaputt\n\nb@example.org; x@y@z"),
        );
    }

    public function testAcceptsOldSingleAddress(): void
    {
        $this->alert(['h5pAlertEmail' => 'team@example.org'])->send('Fehler');

        $this->assertSame('team@example.org', $this->sent[0]->getTo()[0]->getAddress());
    }

    public function testUsesChosenTransport(): void
    {
        $this->alert(['h5pAlertEmail' => 'team@example.org', 'h5pAlertTransport' => 'verein'])->send('Fehler');

        $this->assertSame('verein', $this->sent[0]->getHeaders()->get('X-Transport')?->getBodyAsString());
    }

    public function testIgnoresUnknownTransport(): void
    {
        $this->alert(['h5pAlertEmail' => 'team@example.org', 'h5pAlertTransport' => 'gibtsnicht'])->send('Fehler');

        $this->assertFalse($this->sent[0]->getHeaders()->has('X-Transport'));
    }

    public function testSendsNothingWithoutValidAddress(): void
    {
        $this->assertFalse($this->alert([])->send('Fehler'));
        $this->assertFalse($this->alert(['h5pAlertEmail' => 'keine-adresse'])->send('Fehler'));
        $this->assertCount(0, $this->sent);
    }

    public function testFailedMailStillPauses(): void
    {
        $this->failing = true;
        $alert = $this->alert(['h5pAlertEmail' => 'team@example.org']);

        $this->assertFalse($alert->send('Fehler'));
        $this->failing = false;
        $this->assertFalse($alert->send('Fehler'));
        $this->assertCount(0, $this->sent);
    }

    public function testCronWarnsOnErrors(): void
    {
        $settings = ['h5pAlertEmail' => 'team@example.org', 'h5pEmbedHost' => 'h5p.example.org'];

        $this->cron($settings, new MockResponse('self.addEventListener', ['http_code' => 200, 'response_headers' => ['content-type' => 'text/javascript']]))();
        $this->assertCount(0, $this->sent);

        $this->cron($settings, new MockResponse('Fehler', ['http_code' => 500]))();
        $this->assertCount(1, $this->sent);
        $this->assertStringContainsString('https://h5p.example.org/_h5p/sw.js', (string) $this->sent[0]->getTextBody());

        $this->cron($settings, new MockResponse('', ['error' => 'Verbindung abgelehnt']))();
        $this->assertCount(2, $this->sent);
    }

    public function testCronIsQuietWithoutSettings(): void
    {
        $requests = 0;
        $client = new MockHttpClient(static function () use (&$requests) {
            ++$requests;

            return new MockResponse('', ['http_code' => 500]);
        });
        $framework = $this->framework(['h5pEmbedHost' => 'h5p.example.org']);

        (new PlayerHealthCron(new EmbedHost($framework), $this->alert(['h5pEmbedHost' => 'h5p.example.org']), $client))();

        $this->assertSame(0, $requests);
    }

    /**
     * @param array<string, string> $settings
     */
    private function cron(array $settings, MockResponse $response): PlayerHealthCron
    {
        return new PlayerHealthCron(new EmbedHost($this->framework($settings)), $this->alert($settings), new MockHttpClient($response));
    }

    /**
     * @param array<string, string> $settings
     */
    private function alert(array $settings): PlayerAlert
    {
        $mailer = new class($this) implements MailerInterface {
            public function __construct(private readonly PlayerAlertTest $test)
            {
            }

            public function send(RawMessage $message, Envelope|null $envelope = null): void
            {
                $this->test->deliver($message);
            }
        };

        $transports = new AvailableTransports();
        $transports->addTransport(new TransportConfig('verein', 'verein@example.org'));

        return new PlayerAlert($this->framework($settings), $mailer, $transports, new ArrayAdapter());
    }

    public function deliver(RawMessage $message): void
    {
        if ($this->failing) {
            throw new TransportException('Kein Versand möglich');
        }

        \assert($message instanceof Email);
        $this->sent[] = $message;
    }

    /**
     * @param array<string, string> $settings
     */
    private function framework(array $settings): ContaoFramework
    {
        $config = $this->createStub(Adapter::class);
        $config->method('__call')->willReturnCallback(static fn (string $method, array $args) => 'get' === $method ? ($settings[$args[0]] ?? null) : null);

        $framework = $this->createStub(ContaoFramework::class);
        $framework->method('getAdapter')->willReturnCallback(static fn (string $class) => Config::class === $class ? $config : null);

        return $framework;
    }
}
