<?php

declare(strict_types=1);

$GLOBALS['TL_DCA']['tl_settings']['palettes']['default'] .= ';{h5p_legend},h5pEmbedHost';

$GLOBALS['TL_DCA']['tl_settings']['fields']['h5pEmbedHost'] = [
    'inputType' => 'text',
    'eval' => ['maxlength' => 253, 'nospace' => true, 'tl_class' => 'w50'],
];
