<?php

declare(strict_types=1);

$GLOBALS['TL_LANG']['tl_settings']['h5p_legend'] = 'H5P';
$GLOBALS['TL_LANG']['tl_settings']['h5pEmbedHost'] = ['H5P subdomain', 'Dedicated subdomain for the H5P player, e.g. "h5p.example.org" (without https://). H5P content is only loaded and executed there, always via https. Without it the content element renders nothing.'];
$GLOBALS['TL_LANG']['tl_settings']['h5pEmbedHostInvalid'] = 'Please enter the plain host name of a subdomain (at least three labels, e.g. h5p.example.org; no scheme, port or path).';
$GLOBALS['TL_LANG']['tl_settings']['h5pEmbedHostTaken'] = 'The H5P subdomain must not be the domain of the Contao website or the back end.';
