<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Tests\Storage;

use Kikmedia\ContaoH5pBundle\Storage\StoragePaths;
use Kikmedia\ContaoH5pBundle\Storage\UnsafePathException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StoragePathsTest extends TestCase
{
    public function testResolvesInsideBase(): void
    {
        $paths = new StoragePaths('/srv/var/h5p');

        $this->assertSame('/srv/var/h5p/content/3/images/a.png', $paths->resolve($paths->contentDir(3), 'images/a.png'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafe(): iterable
    {
        yield 'Elternordner' => ['../4/x.png'];
        yield 'tief' => ['images/../../../../etc/passwd'];
        yield 'kodiert' => ['%2e%2e/x'];
        yield 'doppelt kodiert' => ['%252e%252e/x'];
        yield 'absolut' => ['/etc/passwd'];
        yield 'Backslash' => ['..\\x'];
        yield 'Nullbyte' => ["a.png\0.php"];
        yield 'leer' => [''];
        yield 'Basis selbst' => ['.'];
    }

    #[DataProvider('unsafe')]
    public function testRejectsUnsafePaths(string $relative): void
    {
        $paths = new StoragePaths('/srv/var/h5p');

        $this->expectException(UnsafePathException::class);
        $paths->resolve($paths->contentDir(3), $relative);
    }

    public function testAssertInsideRejectsForeignPath(): void
    {
        $paths = new StoragePaths('/srv/var/h5p');

        $this->expectException(UnsafePathException::class);
        $paths->assertInside($paths->tmp(), '/srv/var/h5p/libraries/x');
    }
}
