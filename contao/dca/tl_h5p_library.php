<?php

declare(strict_types=1);

use Contao\DataContainer;
use Contao\DC_Table;

$GLOBALS['TL_DCA']['tl_h5p_library'] = [
    'config' => [
        'dataContainer' => DC_Table::class,

        'closed' => true,
        'notEditable' => true,
        'notCopyable' => true,
        'sql' => [
            'keys' => [
                'id' => 'primary',
                'machineName,majorVersion,minorVersion' => 'unique',
            ],
        ],
    ],

    'list' => [
        'sorting' => [
            'mode' => DataContainer::MODE_SORTABLE,
            'fields' => ['machineName'],
            'flag' => DataContainer::SORT_INITIAL_LETTER_ASC,
            'panelLayout' => 'filter;search,limit',
        ],
        'label' => [
            'fields' => ['title', 'machineName', 'majorVersion', 'minorVersion', 'patchVersion'],
            'format' => '%s <span class="label-info">[%s %s.%s.%s]</span>',
        ],
        'global_operations' => [
            'h5p_upload' => [
                'route' => 'contao_h5p_backend_upload',
                'class' => 'header_new',
            ],
        ],
        'operations' => [
            'delete',
            'show',
        ],
    ],

    'fields' => [
        'id' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'autoincrement' => true]],
        'tstamp' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'machineName' => [
            'search' => true,
            'sql' => ['type' => 'string', 'length' => 127, 'default' => ''],
        ],
        'title' => [
            'search' => true,
            'sql' => ['type' => 'string', 'length' => 255, 'default' => ''],
        ],
        'majorVersion' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'minorVersion' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'patchVersion' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'runnable' => [
            'filter' => true,
            'sql' => ['type' => 'boolean', 'default' => false],
        ],
        'restricted' => ['sql' => ['type' => 'boolean', 'default' => false]],
        'fullscreen' => ['sql' => ['type' => 'boolean', 'default' => false]],
        'embedTypes' => ['sql' => ['type' => 'string', 'length' => 255, 'default' => '']],
        'preloadedJs' => ['sql' => ['type' => 'text', 'notnull' => false]],
        'preloadedCss' => ['sql' => ['type' => 'text', 'notnull' => false]],
        'dropLibraryCss' => ['sql' => ['type' => 'text', 'notnull' => false]],
        'semantics' => ['sql' => ['type' => 'text', 'length' => 4294967295, 'notnull' => false]],
        'tutorialUrl' => ['sql' => ['type' => 'string', 'length' => 1023, 'default' => '']],
        'hasIcon' => ['sql' => ['type' => 'boolean', 'default' => false]],
        'addTo' => ['sql' => ['type' => 'text', 'notnull' => false]],
        'metadataSettings' => ['sql' => ['type' => 'text', 'notnull' => false]],
    ],
];
