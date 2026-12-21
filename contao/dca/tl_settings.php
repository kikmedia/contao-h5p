<?php

declare(strict_types=1);

$GLOBALS['TL_DCA']['tl_settings']['palettes']['default'] .= ';{h5p_legend},h5pEmbedHost,h5pAlertEmail,h5pAlertTransport';

$GLOBALS['TL_DCA']['tl_settings']['fields']['h5pEmbedHost'] = [
    'inputType' => 'text',
    'eval' => ['maxlength' => 253, 'nospace' => true, 'tl_class' => 'w50'],
];

$GLOBALS['TL_DCA']['tl_settings']['fields']['h5pAlertEmail'] = [
    'inputType' => 'listWizard',
    'eval' => ['rgxp' => 'email', 'maxlength' => 255, 'decodeEntities' => true, 'allowHtml' => false, 'tl_class' => 'w50 clr'],
];

$GLOBALS['TL_DCA']['tl_settings']['fields']['h5pAlertTransport'] = [
    'inputType' => 'select',
    'eval' => ['includeBlankOption' => true, 'tl_class' => 'w50'],
];
