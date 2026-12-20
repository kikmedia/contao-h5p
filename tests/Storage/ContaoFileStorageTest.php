<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Tests\Storage;

use Kikmedia\ContaoH5pBundle\H5p\ContaoFileStorage;
use Kikmedia\ContaoH5pBundle\Storage\StoragePaths;
use Kikmedia\ContaoH5pBundle\Storage\UnsafePathException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class ContaoFileStorageTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/h5p-storage-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    public function testSavesFileFromZipInsideTmp(): void
    {
        $storage = new ContaoFileStorage(new StoragePaths($this->root));
        $tmp = $storage->getTmpPath();

        $this->assertTrue($storage->saveFileFromZip($tmp, 'content/images/a.png', $this->stream('png')));
        $this->assertFileExists($tmp.'/content/images/a.png');
    }

    public function testBlocksZipSlip(): void
    {
        $storage = new ContaoFileStorage(new StoragePaths($this->root));
        $tmp = $storage->getTmpPath();

        $this->expectException(UnsafePathException::class);
        $storage->saveFileFromZip($tmp, '../../libraries/evil.js', $this->stream('x'));
    }

    public function testBlocksTargetOutsideTmp(): void
    {
        $storage = new ContaoFileStorage(new StoragePaths($this->root));

        $this->expectException(UnsafePathException::class);
        $storage->saveFileFromZip($this->root.'/libraries', 'evil.js', $this->stream('x'));
    }

    public function testSanitizesSvg(): void
    {
        $storage = new ContaoFileStorage(new StoragePaths($this->root));
        $tmp = $storage->getTmpPath();
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><rect onload="alert(2)" width="1" height="1"/></svg>';

        $storage->saveFileFromZip($tmp, 'H5P.Foo-1.0/icon.svg', $this->stream($svg));
        $clean = (string) file_get_contents($tmp.'/H5P.Foo-1.0/icon.svg');

        $this->assertStringNotContainsString('script', $clean);
        $this->assertStringNotContainsString('onload', $clean);
    }

    /**
     * @return resource
     */
    public function testStopsWhenRealUnpackedSizeExceedsLimit(): void
    {
        $storage = new ContaoFileStorage(new StoragePaths($this->root), 100);
        $tmp = $storage->getTmpPath();

        $this->assertTrue($storage->saveFileFromZip($tmp, 'content/a.txt', $this->stream(str_repeat('a', 60))));

        $this->expectException(\RuntimeException::class);
        $storage->saveFileFromZip($tmp, 'content/b.txt', $this->stream(str_repeat('b', 60)));
    }

    public function testResetAllowsNextImport(): void
    {
        $storage = new ContaoFileStorage(new StoragePaths($this->root), 100);
        $tmp = $storage->getTmpPath();
        $storage->saveFileFromZip($tmp, 'content/a.txt', $this->stream(str_repeat('a', 90)));
        $storage->resetUnpackedBytes();

        $this->assertTrue($storage->saveFileFromZip($tmp, 'content/b.txt', $this->stream(str_repeat('b', 90))));
    }

    private function stream(string $data)
    {
        $stream = fopen('php://memory', 'r+');
        \assert(\is_resource($stream));
        fwrite($stream, $data);
        rewind($stream);

        return $stream;
    }
}
