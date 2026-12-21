<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Tests\EventListener;

use Contao\CoreBundle\Mailer\AvailableTransports;
use Doctrine\DBAL\Connection;
use Kikmedia\ContaoH5pBundle\EventListener\SettingsListener;
use Kikmedia\ContaoH5pBundle\Repository\H5pRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;

final class SettingsAlertEmailTest extends TestCase
{
    public function testNormalisesOneAddressPerLine(): void
    {
        $this->assertSame(serialize(['team@example.org', 'leitung@example.org']), $this->listener()->validateAlertEmail(serialize([' team@example.org ', '', 'leitung@example.org', 'TEAM@example.org'])));
        $this->assertSame(serialize(['team@example.org', 'leitung@example.org']), $this->listener()->validateAlertEmail(['team@example.org', 'leitung@example.org']));
        $this->assertSame('', $this->listener()->validateAlertEmail(''));
    }

    public function testShowsOldSingleAddressAsList(): void
    {
        $this->assertSame(serialize(['team@example.org']), $this->listener()->loadAlertEmail('team@example.org'));
        $this->assertSame(serialize(['a@example.org']), $this->listener()->loadAlertEmail(serialize(['a@example.org'])));
        $this->assertSame('', $this->listener()->loadAlertEmail(''));
    }

    public function testRejectsInvalidAddresses(): void
    {
        $this->expectExceptionMessage('tl_settings.h5pAlertEmailInvalid:kaputt');

        $this->listener()->validateAlertEmail(serialize(['team@example.org', 'kaputt']));
    }

    public function testRejectsTooManyAddresses(): void
    {
        $this->expectExceptionMessage('tl_settings.h5pAlertEmailTooMany:20');

        $this->listener()->validateAlertEmail(array_map(static fn (int $i): string => "a$i@example.org", range(1, 21)));
    }

    private function listener(): SettingsListener
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id, array $p) => $id.':'.implode(',', $p));

        return new SettingsListener(new H5pRepository($this->createStub(Connection::class)), new RequestStack(), $translator, new AvailableTransports());
    }
}
