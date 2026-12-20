<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Tests\Package;

use Kikmedia\ContaoH5pBundle\Package\PackageInspector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PackageInspectorTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir().'/h5p-test-'.bin2hex(random_bytes(4)).'.h5p';
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function testAcceptsWellFormedPackage(): void
    {
        $this->zip(['h5p.json' => '{}', 'content/content.json' => '{}', 'H5P.Foo-1.0/library.json' => '{}']);

        $this->assertSame([], (new PackageInspector(1024 * 1024, 100))->inspect($this->file));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badNames(): iterable
    {
        yield 'Zip-Slip' => ['../evil.php'];
        yield 'Zip-Slip verschachtelt' => ['content/../../evil.php'];
        yield 'absolut' => ['/etc/passwd'];
        yield 'Backslash' => ['content\\..\\evil.php'];
        yield 'kodiert' => ['content/%2e%2e/evil.php'];
        yield 'Steuerzeichen' => ["content/a\nb.png"];
        yield 'Laufwerk' => ['C:/evil.php'];
    }

    #[DataProvider('badNames')]
    public function testRejectsDangerousEntryNames(string $name): void
    {
        $this->zip(['h5p.json' => '{}', $name => 'x']);

        $this->assertNotSame([], (new PackageInspector(1024 * 1024, 100))->inspect($this->file));
    }

    public function testRejectsSymlinks(): void
    {
        $zip = new \ZipArchive();
        $zip->open($this->file, \ZipArchive::CREATE);
        $zip->addFromString('h5p.json', '{}');
        $zip->addFromString('content/link', '/etc/passwd');
        $zip->setExternalAttributesName('content/link', \ZipArchive::OPSYS_UNIX, (0o120777 << 16));
        $zip->close();

        $this->assertContains(
            'Das Paket enthält einen symbolischen Link. Das ist nicht erlaubt.',
            (new PackageInspector(1024 * 1024, 100))->inspect($this->file),
        );
    }

    public function testRejectsTooManyFiles(): void
    {
        $this->zip(['h5p.json' => '{}', 'a.json' => '{}', 'b.json' => '{}']);

        $this->assertNotSame([], (new PackageInspector(1024 * 1024, 2))->inspect($this->file));
    }

    public function testRejectsZipBomb(): void
    {
        $this->zip(['h5p.json' => '{}', 'content/big.txt' => str_repeat('a', 10000)]);

        $this->assertSame(
            ['Das entpackte Paket wäre größer als erlaubt.'],
            (new PackageInspector(5000, 100))->inspect($this->file),
        );
    }

    public function testRejectsMissingH5pJson(): void
    {
        $this->zip(['content/content.json' => '{}']);

        $this->assertNotSame([], (new PackageInspector(1024 * 1024, 100))->inspect($this->file));
    }

    public function testRejectsNonZip(): void
    {
        file_put_contents($this->file, 'not a zip');

        $this->assertSame(['Die Datei ist kein gültiges ZIP-Archiv.'], (new PackageInspector(1024, 10))->inspect($this->file));
    }

    /**
     * @param array<string, string> $entries
     */
    private function zip(array $entries): void
    {
        $zip = new \ZipArchive();
        $zip->open($this->file, \ZipArchive::CREATE);

        foreach ($entries as $name => $data) {
            $zip->addFromString($name, $data);
        }

        $zip->close();
    }
}
