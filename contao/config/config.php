<?php

declare(strict_types=1);

$GLOBALS['BE_MOD']['content']['h5p'] = [
    'tables' => ['tl_h5p_content'],
];

$GLOBALS['BE_MOD']['system']['h5p_libraries'] = [
    'tables' => ['tl_h5p_library'],
];

$GLOBALS['TL_PERMISSIONS'][] = 'h5p_permissions';
