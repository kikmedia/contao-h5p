<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Tests\H5p;

use Contao\CoreBundle\Framework\Adapter;
use Contao\CoreBundle\Framework\ContaoFramework;
use Kikmedia\ContaoH5pBundle\H5p\EmbedHost;
use Kikmedia\ContaoH5pBundle\H5p\H5pUrls;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\YamlFileLoader;
use Symfony\Component\Routing\RequestContext;

final class H5pUrlsTest extends TestCase
{
    public function testBaseUrlsMatchTheRoutes(): void
    {
        $routes = (new YamlFileLoader(new FileLocator(\dirname(__DIR__, 2).'/config')))->load('routes.yaml');
        $generator = new UrlGenerator($routes, new RequestContext('', 'GET', 'h5p.example.org', 'https'));
        $generator->setStrictRequirements(true);

        $config = $this->createStub(Adapter::class);
        $config->method('__call')->willReturn('h5p.example.org');
        $framework = $this->createStub(ContaoFramework::class);
        $framework->method('getAdapter')->willReturn($config);

        $urls = new H5pUrls($generator, new EmbedHost($framework));

        $this->assertSame('https://h5p.example.org/_h5p/files', $urls->filesBase());
        $this->assertSame('https://h5p.example.org/_h5p/core/js', $urls->coreScriptsBase());
        $this->assertSame('https://h5p.example.org/_h5p/core/js/h5p.js', $urls->core('js/h5p.js'));
    }
}
