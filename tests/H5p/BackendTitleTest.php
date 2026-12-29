<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Tests\H5p;

use Kikmedia\ContaoH5pBundle\H5p\BackendTitle;
use Kikmedia\ContaoH5pBundle\H5p\ContentTitle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BackendTitleTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function titles(): iterable
    {
        yield 'Apostroph' => ["Drag'N Resize"];
        yield 'HTML' => ['<b>XSS</b>'];
        yield 'Attribut-Ausbruch' => ['T"<img src=x onerror="window.__xss=1">'];
        yield 'Kaufmanns-Und' => ['A & B'];
        yield 'Einfügemarke' => ['{{date}}'];
    }

    #[DataProvider('titles')]
    public function testLabelIsEncodedExactlyOnce(string $plain): void
    {
        $stored = ContentTitle::encode($plain);

        foreach ([true, false] as $escapes) {
            $label = (new BackendTitle($escapes))->label($stored);

            $this->assertSame($plain, html_entity_decode($label, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $this->assertStringNotContainsString('<', $label);
            $this->assertStringNotContainsString('"', $label);
            $this->assertStringNotContainsString('{{', $label);
        }
    }

    #[DataProvider('titles')]
    public function testValueIsPlainWhenContaoEscapes(string $plain): void
    {
        $this->assertSame($plain, (new BackendTitle(true))->value(ContentTitle::encode($plain)));
    }

    #[DataProvider('titles')]
    public function testValueIsEncodedOnceWhenContaoPrintsRaw(string $plain): void
    {
        $value = (new BackendTitle(false))->value(ContentTitle::encode($plain));

        $this->assertSame($plain, html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $this->assertStringNotContainsString('<', $value);
        $this->assertStringNotContainsString('"', $value);
    }

    public function testAcceptsTitlesSavedByContaoFiveBackend(): void
    {
        $saved = 'A&#39;B & &#60;i&#62;C&#60;/i&#62; &#34;D&#34;';

        $this->assertSame('A\'B & <i>C</i> "D"', (new BackendTitle(true))->value($saved));
        $this->assertSame('A&#039;B &amp; &lt;i&gt;C&lt;/i&gt; &quot;D&quot;', (new BackendTitle(false))->label($saved));
    }

    public function testFieldRoundTripKeepsCanonicalStorage(): void
    {
        $stored = ContentTitle::encode('<b>XSS</b>');
        $title = new BackendTitle(true);

        $this->assertSame('<b>XSS</b>', $title->fieldValue($stored));
        $this->assertSame($stored, $title->storeValue($title->fieldValue($stored)));
        $this->assertSame($stored, $title->storeValue('&#60;b&#62;XSS&#60;/b&#62;'));
    }
}
