<?php

declare(strict_types=1);

use Contao\DataContainer;
use Contao\DC_Table;

$GLOBALS['TL_DCA']['tl_h5p_content'] = [
    'config' => [
        'dataContainer' => DC_Table::class,

        'notCreatable' => true,
        'notCopyable' => true,
        'enableVersioning' => true,
        'sql' => [
            'keys' => [
                'id' => 'primary',
                'libraryId' => 'index',
                'slug' => 'index',
            ],
        ],
    ],

    'list' => [
        'sorting' => [
            'mode' => DataContainer::MODE_SORTABLE,
            'fields' => ['title'],
            'flag' => DataContainer::SORT_INITIAL_LETTER_ASC,
            'panelLayout' => 'filter;search,limit',
        ],
        'label' => [
            'fields' => ['title', 'libraryId:tl_h5p_library.title'],
            'format' => '%s <span class="label-info">[%s]</span>',
        ],
        'global_operations' => [
            'h5p_upload' => [
                'route' => 'contao_h5p_backend_upload',
                'class' => 'header_new',
                'attributes' => 'data-action="contao--scroll-offset#store"',
            ],
        ],
        'operations' => [
            'edit',
            'toggle' => [
                'href' => 'act=toggle&amp;field=published',
                'icon' => 'visible.svg',
                'showInHeader' => true,
            ],
            'delete',
            'show',
        ],
    ],

    'palettes' => [
        'default' => '{title_legend},title;{display_legend},showFrame,showCopyright;{publish_legend},published',
    ],

    'fields' => [
        'id' => [
            'sql' => ['type' => 'integer', 'unsigned' => true, 'autoincrement' => true],
        ],
        'tstamp' => [
            'sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0],
        ],
        'createdAt' => [
            'sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0],
        ],
        'author' => [
            'foreignKey' => 'tl_user.name',
            'relation' => ['type' => 'hasOne', 'load' => 'lazy'],
            'sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0],
        ],
        'title' => [
            'search' => true,
            'exclude' => false,
            'inputType' => 'text',
            'eval' => ['mandatory' => true, 'maxlength' => 255, 'tl_class' => 'w50'],
            'sql' => ['type' => 'string', 'length' => 255, 'default' => ''],
        ],
        'slug' => [
            'sql' => ['type' => 'string', 'length' => 127, 'default' => ''],
        ],
        'libraryId' => [
            'filter' => true,
            'foreignKey' => 'tl_h5p_library.title',
            'relation' => ['type' => 'belongsTo', 'load' => 'lazy'],
            'sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0],
        ],

        'parameters' => [
            'sql' => ['type' => 'text', 'length' => 4294967295, 'notnull' => false],
        ],

        'filtered' => [
            'sql' => ['type' => 'text', 'length' => 4294967295, 'notnull' => false],
        ],
        'metadata' => [
            'sql' => ['type' => 'text', 'length' => 65535, 'notnull' => false],
        ],
        'embedType' => [
            'sql' => ['type' => 'string', 'length' => 127, 'default' => ''],
        ],
        'language' => [
            'sql' => ['type' => 'string', 'length' => 32, 'default' => ''],
        ],
        'showFrame' => [
            'exclude' => false,
            'inputType' => 'checkbox',
            'eval' => ['tl_class' => 'w50'],
            'sql' => ['type' => 'boolean', 'default' => false],
        ],
        'showCopyright' => [
            'exclude' => false,
            'inputType' => 'checkbox',
            'eval' => ['tl_class' => 'w50'],
            'sql' => ['type' => 'boolean', 'default' => true],
        ],
        'offlineVersion' => [
            'sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0],
        ],
        'published' => [
            'toggle' => true,
            'filter' => true,
            'inputType' => 'checkbox',
            'eval' => ['doNotCopy' => true],
            'sql' => ['type' => 'boolean', 'default' => false],
        ],
    ],
];
