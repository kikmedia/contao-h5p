<?php

declare(strict_types=1);

$GLOBALS['TL_LANG']['tl_settings']['h5p_legend'] = 'H5P';
$GLOBALS['TL_LANG']['tl_settings']['h5pEmbedHost'] = ['H5P subdomain', 'Dedicated subdomain for the H5P player, e.g. "h5p.example.org" (without https://). H5P content is only loaded and executed there, always via https. Without it the content element renders nothing.'];
$GLOBALS['TL_LANG']['tl_settings']['h5pEmbedHostInvalid'] = 'Please enter the plain host name of a subdomain (at least three labels, e.g. h5p.example.org; no scheme, port or path).';
$GLOBALS['TL_LANG']['tl_settings']['h5pEmbedHostTaken'] = 'The H5P subdomain must not be the domain of the Contao website or the back end.';
$GLOBALS['TL_LANG']['tl_settings']['h5pAlertEmail'] = ['Send warnings to', 'E-mail addresses for warnings when the H5P player cannot be reached (hourly check and reports from devices), one address per line. At most one e-mail per hour. Leave empty to send no warnings.'];
$GLOBALS['TL_LANG']['tl_settings']['h5pAlertTransport'] = ['Sender for warnings', 'Mailer transport from the Contao configuration. Without a selection the default mailer is used with the administrator e-mail address as sender.'];
$GLOBALS['TL_LANG']['tl_settings']['h5pAlertEmailInvalid'] = 'Invalid e-mail address: %s';
$GLOBALS['TL_LANG']['tl_settings']['h5pAlertEmailTooMany'] = 'Please enter at most %s addresses.';
