<?php

declare(strict_types=1);

$GLOBALS['TL_DCA']['tl_h5p_option'] = [
    'config' => [
        'sql' => [
            'keys' => [
                'id' => 'primary',
                'name' => 'unique',
            ],
        ],
    ],
    'fields' => [
        'id' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'autoincrement' => true]],
        'name' => ['sql' => ['type' => 'string', 'length' => 127, 'default' => '']],
        'value' => ['sql' => ['type' => 'text', 'notnull' => false]],
    ],
];
