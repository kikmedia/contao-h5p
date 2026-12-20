<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Tests\H5p;

use Kikmedia\ContaoH5pBundle\H5p\ContentValidator;
use PHPUnit\Framework\TestCase;

final class ContentValidatorTest extends TestCase
{
    public function testRemovesNonBooleanValues(): void
    {
        $group = (object) ['show' => '<img src=x onerror=alert(1)>', 'enabled' => true];
        $this->validator()->validateGroup($group, (object) [
            'type' => 'group',
            'fields' => [
                (object) ['name' => 'show', 'type' => 'boolean'],
                (object) ['name' => 'enabled', 'type' => 'boolean'],
            ],
        ], false);

        $this->assertFalse(property_exists($group, 'show'));
        $this->assertTrue($group->enabled);
    }

    public function testRemovesGroupThatIsNoObject(): void
    {
        $outer = (object) ['opts' => '<svg onload=alert(2)>'];
        $this->validator()->validateGroup($outer, (object) [
            'type' => 'group',
            'fields' => [
                (object) ['name' => 'opts', 'type' => 'group', 'fields' => [
                    (object) ['name' => 'a', 'type' => 'boolean'],
                    (object) ['name' => 'b', 'type' => 'boolean'],
                ]],
            ],
        ], false);

        $this->assertFalse(property_exists($outer, 'opts'));
    }

    public function testRemovesLibraryWithStringParams(): void
    {
        $value = (object) ['library' => 'H5P.Text 1.1', 'params' => '<img src=x onerror=alert(3)>'];
        $this->validator()->validateLibrary($value, (object) ['options' => ['H5P.Text 1.1']]);

        $this->assertNull($value);
    }

    public function testMetadataSourceOnlyHttp(): void
    {
        $validator = $this->validator();

        $this->assertArrayNotHasKey('source', $validator->validateMetadata(['title' => 'x', 'source' => 'javascript:alert(document.domain)']));
        $this->assertSame('https://example.org', $validator->validateMetadata(['title' => 'x', 'source' => 'https://example.org'])['source']);
    }

    private function validator(): ContentValidator
    {
        $framework = $this->createStub(\H5PFrameworkInterface::class);
        $framework->method('t')->willReturnArgument(0);

        return new ContentValidator($framework, null);
    }
}
