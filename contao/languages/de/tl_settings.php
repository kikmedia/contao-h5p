<?php

declare(strict_types=1);

$GLOBALS['TL_LANG']['tl_settings']['h5p_legend'] = 'H5P';
$GLOBALS['TL_LANG']['tl_settings']['h5pEmbedHost'] = ['H5P-Subdomain', 'Eigene Subdomain für den H5P-Player, z. B. „h5p.example.org“ (ohne https://). Nur dort werden H5P-Inhalte geladen und ausgeführt, immer über https. Ohne Eintrag zeigt das Inhaltselement nichts an.'];
$GLOBALS['TL_LANG']['tl_settings']['h5pEmbedHostInvalid'] = 'Bitte einen reinen Hostnamen einer Subdomain eingeben (mindestens drei Teile, z. B. h5p.example.org; ohne Schema, Port und Pfad).';
$GLOBALS['TL_LANG']['tl_settings']['h5pEmbedHostTaken'] = 'Die H5P-Subdomain darf nicht die Domain der Contao-Seite oder des Backends sein.';
