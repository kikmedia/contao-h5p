<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Tests\Config;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class BundleSetupTest extends TestCase
{
    public function testEveryBindingIsUsedByAConstructor(): void
    {
        $root = \dirname(__DIR__, 2);
        $config = Yaml::parseFile($root.'/config/services.yaml');
        $arguments = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/src', \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ('php' !== $file->getExtension()) {
                continue;
            }

            $class = 'Kikmedia\\ContaoH5pBundle\\'.strtr(substr($file->getPathname(), \strlen($root.'/src/'), -4), '/', '\\');

            if (!class_exists($class)) {
                continue;
            }

            foreach ((new \ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
                $arguments['$'.$parameter->getName()] = true;
            }
        }

        $this->assertSame([], array_values(array_diff(array_keys($config['services']['_defaults']['bind']), array_keys($arguments))));
    }

    public function testTemplateDirectoryIsNamespaceRoot(): void
    {
        $this->assertFileExists(\dirname(__DIR__, 2).'/contao/templates/.twig-root');
    }
}
