<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Editor;

/**
 * Andockstelle für einen Editor. Die Umsetzung prüft alles serverseitig; Aufrufer prüfen vorher die Rechte
 * (H5pPermissions::EDIT_CONTENT).
 */
interface EditorStorageInterface
{
    /**
     * Prüft Bibliothek, Parameter (ContentValidator) und Metadaten (MetadataSanitizer), kodiert den Titel und speichert.
     * Neue Inhalte bleiben unveröffentlicht. Löst danach ContentSavedEvent aus.
     *
     * @param string               $library    z. B. "H5P.TrueFalse 1.8"
     * @param string               $parameters JSON-Objekt der Inhaltsparameter (ohne Metadaten)
     * @param array<string, mixed> $metadata
     *
     * @throws InvalidContentException
     *
     * @return int ID des Inhalts in tl_h5p_content
     */
    public function saveContent(int|null $contentId, string $library, string $parameters, array $metadata, string $title): int;

    /**
     * @return array{id: int, library: string, parameters: string, metadata: array<string, mixed>, title: string}|null Titel dekodiert
     */
    public function loadContent(int $contentId): array|null;

    public function deleteContent(int $contentId): void;

    public function loadSemantics(string $machineName, int $majorVersion, int $minorVersion): string|null;

    /**
     * Installierte, ausführbare Bibliotheken in der neuesten Version.
     *
     * @return list<array{machineName: string, majorVersion: int, minorVersion: int, patchVersion: int, title: string, restricted: bool, metadataSettings: string|null, tutorialUrl: string}>
     */
    public function loadLibraries(): array;

    /**
     * Eine installierte Bibliothek, auch nicht ausführbare (Unterinhalte wie H5P.Image).
     *
     * @return array{machineName: string, majorVersion: int, minorVersion: int, patchVersion: int, title: string, restricted: bool, metadataSettings: string|null, tutorialUrl: string}|null
     */
    public function loadLibrary(string $machineName, int $majorVersion, int $minorVersion): array|null;

    /**
     * Übersetzung einer Bibliothek (language/{code}.json) oder null.
     */
    public function loadLanguage(string $machineName, int $majorVersion, int $minorVersion, string $language): string|null;

    /**
     * @return list<string> Sprachcodes, für die eine Übersetzung vorliegt
     */
    public function loadLanguages(string $machineName, int $majorVersion, int $minorVersion): array;
}
