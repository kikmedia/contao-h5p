<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Package;

final class PackageInspector
{
    private const S_IFMT = 0o170000;

    private const S_IFLNK = 0o120000;

    public function __construct(
        private readonly int $maxUnpackedSize,
        private readonly int $maxFiles,
    ) {
    }

    /**
     * @return list<string> Fehlermeldungen; leer, wenn das Paket die Vorprüfung besteht
     */
    public function inspect(string $file): array
    {
        $zip = new \ZipArchive();

        if (true !== $zip->open($file, \ZipArchive::RDONLY)) {
            return ['Die Datei ist kein gültiges ZIP-Archiv.'];
        }

        try {
            return $this->inspectArchive($zip);
        } finally {
            $zip->close();
        }
    }

    /**
     * @return list<string>
     */
    private function inspectArchive(\ZipArchive $zip): array
    {
        $errors = [];

        if ($zip->numFiles > $this->maxFiles) {
            return [\sprintf('Das Paket enthält %d Einträge, erlaubt sind höchstens %d.', $zip->numFiles, $this->maxFiles)];
        }

        $total = 0;
        $hasH5pJson = false;

        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $stat = $zip->statIndex($i);

            if (false === $stat) {
                return ['Ein Eintrag im Paket ist nicht lesbar.'];
            }

            $name = (string) $stat['name'];
            $total += (int) $stat['size'];

            if ($total > $this->maxUnpackedSize) {
                return ['Das entpackte Paket wäre größer als erlaubt.'];
            }

            $problem = self::checkName($name);

            if (null !== $problem) {
                $errors[] = $problem;

                continue;
            }

            if ($zip->getExternalAttributesIndex($i, $opsys, $attr) && \ZipArchive::OPSYS_UNIX === $opsys) {
                $mode = ($attr >> 16) & 0xFFFF;

                if (self::S_IFLNK === ($mode & self::S_IFMT)) {
                    $errors[] = 'Das Paket enthält einen symbolischen Link. Das ist nicht erlaubt.';
                }
            }

            if ('h5p.json' === $name) {
                $hasH5pJson = true;
            }
        }

        if (!$hasH5pJson) {
            $errors[] = 'Die Datei h5p.json fehlt. Das ist kein H5P-Paket.';
        }

        return array_values(array_unique($errors));
    }

    private static function checkName(string $name): string|null
    {
        if ('' === $name || \strlen($name) > 1024) {
            return 'Das Paket enthält einen Eintrag mit ungültigem Namen.';
        }

        if (1 === preg_match('/[\x00-\x1F\x7F]/', $name)) {
            return 'Das Paket enthält einen Eintrag mit Steuerzeichen im Namen.';
        }

        if (str_contains($name, '\\') || str_contains($name, '%') || str_contains($name, ':')) {
            return 'Das Paket enthält einen Eintrag mit unzulässigen Zeichen im Pfad.';
        }

        if (str_starts_with($name, '/')) {
            return 'Das Paket enthält einen absoluten Pfad.';
        }

        foreach (explode('/', rtrim($name, '/')) as $segment) {
            if ('' === $segment || '.' === $segment || '..' === $segment) {
                return 'Das Paket enthält einen Pfad, der aus dem Zielordner hinausführt.';
            }

            if (\strlen($segment) > 255) {
                return 'Das Paket enthält einen zu langen Dateinamen.';
            }
        }

        if (1 !== preg_match('/\A[A-Za-z0-9._\-\/]+\z/', $name)) {
            return 'Das Paket enthält einen Eintrag mit unzulässigen Zeichen im Namen.';
        }

        return null;
    }
}
