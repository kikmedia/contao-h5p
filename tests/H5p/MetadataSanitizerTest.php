<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Tests\H5p;

use Kikmedia\ContaoH5pBundle\H5p\MetadataSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MetadataSanitizerTest extends TestCase
{
    #[DataProvider('sources')]
    public function testSource(string $source, bool $kept): void
    {
        $result = MetadataSanitizer::sanitize(['title' => 'x', 'source' => $source]);

        $this->assertSame($kept, \array_key_exists('source', $result));
        $this->assertSame('x', $result['title']);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function sources(): iterable
    {
        yield 'https' => ['https://example.org/bild', true];
        yield 'http' => ['http://example.org', true];
        yield 'kodiertes &amp;' => ['https://example.org/?a=1&amp;b=2', true];
        yield 'javascript' => ['javascript:alert(document.domain)', false];
        yield 'JavaScript groß' => ['JavaScript:alert(1)', false];
        yield 'Entity-kodiert' => ['&#106;avascript:alert(1)', false];
        yield 'Leerzeichen vorne' => [' javascript:alert(1)', false];
        yield 'Tab im Schema' => ["java\tscript:alert(1)", false];
        yield 'data' => ['data:text/html,<script>alert(1)</script>', false];
        yield 'relativ' => ['//example.org', false];
        yield 'leer' => ['', false];
    }

    public function testObjectInput(): void
    {
        $this->assertSame([], MetadataSanitizer::sanitize((object) ['source' => 'vbscript:x']));
    }
}
