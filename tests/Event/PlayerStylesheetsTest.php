<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Tests\Event;

use Kikmedia\ContaoH5pBundle\Event\PlayerStylesheetsEvent;
use Kikmedia\ContaoH5pBundle\H5p\PlayerStylesheets;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class PlayerStylesheetsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/h5p-styles-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
        file_put_contents($this->dir.'/kinder.css', '.h5p-text-input{font-size:2em}');
        file_put_contents($this->dir.'/kinder.js', '');
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*') ?: []);
        rmdir($this->dir);
    }

    public function testCollectsStylesheetsOnce(): void
    {
        $calls = 0;
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(PlayerStylesheetsEvent::class, function (PlayerStylesheetsEvent $event) use (&$calls): void {
            ++$calls;
            $event->add('kinder', $this->dir.'/kinder.css');
        });

        $stylesheets = new PlayerStylesheets($dispatcher);

        $this->assertSame(['kinder' => $this->dir.'/kinder.css'], $stylesheets->all());
        $this->assertSame($this->dir.'/kinder.css', $stylesheets->path('kinder'));
        $this->assertNull($stylesheets->path('andere'));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{12}$/', $stylesheets->version('kinder'));
        $this->assertSame(1, $calls);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalid(): iterable
    {
        yield 'Großbuchstaben' => ['Kinder', 'kinder.css'];
        yield 'Pfad im Namen' => ['../kinder', 'kinder.css'];
        yield 'leerer Name' => ['', 'kinder.css'];
        yield 'keine CSS-Datei' => ['kinder', 'kinder.js'];
        yield 'fehlende Datei' => ['kinder', 'fehlt.css'];
    }

    #[DataProvider('invalid')]
    public function testRejectsInvalidStylesheets(string $name, string $file): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new PlayerStylesheetsEvent())->add($name, $this->dir.'/'.$file);
    }
}
