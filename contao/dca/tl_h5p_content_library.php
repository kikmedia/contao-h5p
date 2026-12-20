<?php

declare(strict_types=1);

$GLOBALS['TL_DCA']['tl_h5p_content_library'] = [
    'config' => [
        'sql' => [
            'keys' => [
                'id' => 'primary',
                'contentId,libraryId,dependencyType' => 'unique',
                'libraryId' => 'index',
            ],
        ],
    ],
    'fields' => [
        'id' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'autoincrement' => true]],
        'contentId' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'libraryId' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'dependencyType' => ['sql' => ['type' => 'string', 'length' => 31, 'default' => '']],
        'weight' => ['sql' => ['type' => 'smallint', 'unsigned' => true, 'default' => 0]],
        'dropCss' => ['sql' => ['type' => 'boolean', 'default' => false]],
    ],
];
