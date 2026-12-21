<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Tests\Controller;

use Contao\CoreBundle\Csrf\ContaoCsrfTokenManager;
use Kikmedia\ContaoH5pBundle\Alert\PlayerAlert;
use Kikmedia\ContaoH5pBundle\Controller\Frontend\ReportController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class ReportControllerTest extends TestCase
{
    public function testRejectsInvalidToken(): void
    {
        $alert = $this->createMock(PlayerAlert::class);
        $alert->expects($this->never())->method('send');

        $this->expectException(AccessDeniedHttpException::class);

        $this->controller($alert, false)(Request::create('https://www.example.org/_contao-h5p/meldung', 'POST', ['REQUEST_TOKEN' => 'x']));
    }

    public function testReportsPageWithoutForeignData(): void
    {
        $alert = $this->createMock(PlayerAlert::class);
        $alert->expects($this->exactly(2))->method('send')->willReturnCallback(function (string $reason, array $details): bool {
            static $call = 0;
            ++$call;
            $this->assertSame(1 === $call ? 'https://www.example.org/biene-2' : '(unbekannt)', $details['Seite']);
            $this->assertSame(1 === $call ? 'ja' : 'nein', $details['Gerät online']);

            return true;
        });

        $controller = $this->controller($alert, true);
        $response = $controller(Request::create('https://www.example.org/_contao-h5p/meldung', 'POST', ['REQUEST_TOKEN' => 't', 'page' => '/biene-2', 'online' => '1']));
        $controller(Request::create('https://www.example.org/_contao-h5p/meldung', 'POST', ['REQUEST_TOKEN' => 't', 'page' => 'https://evil.test/<b>', 'online' => '0']));

        $this->assertSame(204, $response->getStatusCode());
    }

    private function controller(PlayerAlert $alert, bool $valid): ReportController
    {
        $tokens = $this->createStub(ContaoCsrfTokenManager::class);
        $tokens->method('isTokenValid')->willReturn($valid);

        return new ReportController($alert, $tokens, 'contao_csrf_token');
    }
}
