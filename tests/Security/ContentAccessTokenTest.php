<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Tests\Security;

use Kikmedia\ContaoH5pBundle\Security\ContentAccessToken;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class ContentAccessTokenTest extends TestCase
{
    public function testAcceptsOwnCookieOnlyForSameContent(): void
    {
        $token = new ContentAccessToken('secret', 3600);
        $cookie = $token->cookie(7, '/_h5p/files/content/7/');

        $request = new Request(cookies: [$cookie->getName() => (string) $cookie->getValue()]);

        $this->assertTrue($token->isValid($request, 7, true));
        $this->assertFalse($token->isValid($request, 8, true));
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertTrue($cookie->isSecure());
    }

    public function testRejectsForgedOrExpiredCookie(): void
    {
        $token = new ContentAccessToken('secret', 3600);
        $other = new ContentAccessToken('other-secret', 3600);
        $forged = $other->cookie(7, '/');

        $this->assertFalse($token->isValid(new Request(cookies: ['h5p_access_7' => (string) $forged->getValue()]), 7, true));
        $this->assertFalse($token->isValid(new Request(cookies: ['h5p_access_7' => '9999999999.0.'.str_repeat('a', 64)]), 7, true));
        $this->assertFalse($token->isValid(new Request(cookies: ['h5p_access_7' => 'garbage']), 7, true));
    }

    public function testPublicCookieEndsWhenContentIsNoLongerPublic(): void
    {
        $token = new ContentAccessToken('secret', 14400);
        $public = self::request($token->cookie(7, '/', false)->getValue());
        $restricted = self::request($token->cookie(7, '/', true)->getValue());

        $this->assertTrue($token->isValid($public, 7, true));
        $this->assertFalse($token->isValid($public, 7, false));
        $this->assertTrue($token->isValid($restricted, 7, false));
    }

    public function testStatusCannotBeChangedByTheClient(): void
    {
        $token = new ContentAccessToken('secret', 14400);
        $value = (string) $token->cookie(7, '/', false)->getValue();
        $forged = preg_replace('/^(\d+)\.0\./', '$1.1.', $value);

        $this->assertNotSame($value, $forged);
        $this->assertFalse($token->isValid(self::request($forged), 7, false));
        $this->assertFalse($token->isValid(self::request($forged), 7, true));
    }

    public function testRejectsExpiredCookieAndLimitsRestrictedLifetime(): void
    {
        $expired = new ContentAccessToken('secret', -10);
        $this->assertFalse($expired->isValid(self::request($expired->cookie(7, '/')->getValue()), 7, true));

        $cookie = (new ContentAccessToken('secret', 14400))->cookie(7, '/', true);
        $this->assertLessThanOrEqual(time() + 3600, $cookie->getExpiresTime());
    }

    public function testOfflinePermissionIsSigned(): void
    {
        $token = new ContentAccessToken('secret', 14400);
        $restricted = (string) $token->cookie(7, '/', true)->getValue();
        $offline = (string) $token->cookie(7, '/', true, true)->getValue();

        $this->assertTrue($token->allowsOffline(self::request($offline), 7));
        $this->assertTrue($token->isValid(self::request($offline), 7, false));
        $this->assertFalse($token->allowsOffline(self::request($offline), 8));
        $this->assertFalse($token->allowsOffline(self::request($restricted), 7));
        $this->assertFalse($token->allowsOffline(self::request(preg_replace('/^(\d+)\.1\./', '$1.2.', $restricted)), 7));
        $this->assertFalse($token->allowsOffline(self::request((string) $token->cookie(7, '/', false, true)->getValue()), 7));
        $this->assertLessThanOrEqual(time() + 3600, $token->cookie(7, '/', true, true)->getExpiresTime());
    }

    public function testDistinguishesExpiredFromForged(): void
    {
        $token = new ContentAccessToken('secret', 14400);
        $expired = (string) (new ContentAccessToken('secret', -10))->cookie(7, '/', true)->getValue();

        $this->assertTrue($token->isExpired(self::request($expired), 7));
        $this->assertTrue($token->isExpired(new Request(), 7));
        $this->assertFalse($token->isExpired(self::request(str_replace('.1.', '.2.', $expired)), 7));
        $this->assertFalse($token->isExpired(self::request((string) $token->cookie(7, '/', false)->getValue()), 7));
    }

    private static function request(string|null $value): Request
    {
        return new Request(cookies: ['h5p_access_7' => (string) $value]);
    }
}
