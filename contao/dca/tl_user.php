<?php

declare(strict_types=1);

use Contao\CoreBundle\DataContainer\PaletteManipulator;

$GLOBALS['TL_DCA']['tl_user']['fields']['h5p_permissions'] = [
    'exclude' => true,
    'inputType' => 'checkbox',
    'options' => ['edit'],
    'reference' => &$GLOBALS['TL_LANG']['tl_user']['h5p_permissions_options'],
    'eval' => ['multiple' => true],
    'sql' => ['type' => 'blob', 'length' => 65535, 'notnull' => false],
];

PaletteManipulator::create()
    ->addLegend('h5p_legend', 'amg_legend', PaletteManipulator::POSITION_BEFORE)
    ->addField('h5p_permissions', 'h5p_legend', PaletteManipulator::POSITION_APPEND)
    ->applyToPalette('extend', 'tl_user')
    ->applyToPalette('custom', 'tl_user')
;
