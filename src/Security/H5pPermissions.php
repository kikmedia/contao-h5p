<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Security;

final class H5pPermissions
{
    /**
     * Inhalte im Editor anlegen und bearbeiten. Subjekt: Inhalts-ID oder null für einen neuen Inhalt.
     */
    public const EDIT_CONTENT = 'contao_h5p.edit_content';

    public const USER_FIELD = 'contao_user.h5p_permissions';
}
