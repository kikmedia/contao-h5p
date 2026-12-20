<?php

declare(strict_types=1);

$GLOBALS['TL_DCA']['tl_content']['palettes']['h5p'] = '{type_legend},type,headline;{h5p_legend},h5pContent;{template_legend:hide},customTpl;{protected_legend:hide},protected;{expert_legend:hide},cssID;{invisible_legend:hide},invisible,start,stop';

$GLOBALS['TL_DCA']['tl_content']['fields']['h5pContent'] = [
    'inputType' => 'select',

    'eval' => ['mandatory' => true, 'includeBlankOption' => true, 'chosen' => true, 'tl_class' => 'w50'],
    'sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0],
];
