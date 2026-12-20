<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\H5p;

use Contao\Config;
use Contao\CoreBundle\Framework\ContaoFramework;
use Symfony\Contracts\Service\ResetInterface;

final class EmbedHost implements ResetInterface
{
    public const PATTERN = '/^(?=.{1,253}$)[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?){2,}$/';

    private string|false|null $host = null;

    public function __construct(private readonly ContaoFramework $framework)
    {
    }

    public static function isValid(string $host): bool
    {
        return 1 === preg_match(self::PATTERN, $host);
    }

    public function get(): string|null
    {
        if (null === $this->host) {
            $this->framework->initialize();
            $value = strtolower(trim((string) $this->framework->getAdapter(Config::class)->get('h5pEmbedHost')));
            $this->host = self::isValid($value) ? $value : false;
        }

        return false === $this->host ? null : $this->host;
    }

    public function parentDomain(): string|null
    {
        $host = $this->get();

        return null === $host ? null : substr($host, strpos($host, '.') + 1);
    }

    public function reset(): void
    {
        $this->host = null;
    }
}
