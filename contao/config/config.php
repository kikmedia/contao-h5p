<?php

declare(strict_types=1);

use Contao\ArrayUtil;

// Eigener Bereich „H5P“ in der Backend-Navigation, direkt nach „Inhalte“.
ArrayUtil::arrayInsert($GLOBALS['BE_MOD'], array_search('content', array_keys($GLOBALS['BE_MOD']), true) + 1, [
    'h5p_bereich' => [
        'h5p' => [
            'tables' => ['tl_h5p_content'],
        ],
        'h5p_libraries' => [
            'tables' => ['tl_h5p_library'],
        ],
    ],
]);
