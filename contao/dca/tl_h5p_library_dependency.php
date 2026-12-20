<?php

declare(strict_types=1);

$GLOBALS['TL_DCA']['tl_h5p_library_dependency'] = [
    'config' => [
        'sql' => [
            'keys' => [
                'id' => 'primary',
                'libraryId,requiredLibraryId' => 'unique',
                'requiredLibraryId' => 'index',
            ],
        ],
    ],
    'fields' => [
        'id' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'autoincrement' => true]],
        'libraryId' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'requiredLibraryId' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'dependencyType' => ['sql' => ['type' => 'string', 'length' => 31, 'default' => '']],
    ],
];
