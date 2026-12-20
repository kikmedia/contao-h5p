<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Security;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Adresse oder Cookie sind nur abgelaufen, nicht gefälscht oder entzogen. Der Service Worker löscht seine Kopie dann nicht.
 */
final class ExpiredAccessException extends HttpException
{
    public const HEADER = 'X-H5P-Expired';

    public function __construct()
    {
        parent::__construct(403, 'Zugriff abgelaufen.', null, [self::HEADER => '1']);
    }
}
