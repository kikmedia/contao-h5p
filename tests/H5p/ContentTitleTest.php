<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Tests\H5p;

use Kikmedia\ContaoH5pBundle\H5p\ContentTitle;
use PHPUnit\Framework\TestCase;

final class ContentTitleTest extends TestCase
{
    public function testEncodesHtmlAndInsertTags(): void
    {
        $encoded = ContentTitle::encode("T\"<b>&</script></select><img src=x onerror=alert(1)>{{date}}\nx");

        $this->assertStringNotContainsString('<', $encoded);
        $this->assertStringNotContainsString('>', $encoded);
        $this->assertStringNotContainsString('"', $encoded);
        $this->assertStringNotContainsString('{{', $encoded);
        $this->assertStringNotContainsString("\n", $encoded);
        $this->assertSame("T\"<b>&</script></select><img src=x onerror=alert(1)>{{date}} x", ContentTitle::decode($encoded));
    }

    public function testDoesNotDoubleEncode(): void
    {
        $this->assertSame('A &amp; B', ContentTitle::encode(ContentTitle::encode('A & B')));
    }

    public function testRespectsMaximumLengthWithoutCuttingEntities(): void
    {
        $encoded = ContentTitle::encode(str_repeat('&', 200));

        $this->assertLessThanOrEqual(ContentTitle::MAX_LENGTH, mb_strlen($encoded));
        $this->assertMatchesRegularExpression('/^(&amp;)+$/', $encoded);
    }
}
