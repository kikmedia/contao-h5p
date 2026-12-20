<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\H5p;

/**
 * Entfernt Werte, die H5PContentValidator nur prüft, aber durchlässt.
 */
final class ContentValidator extends \H5PContentValidator
{
    /**
     * @param mixed $bool
     */
    public function validateBoolean(&$bool): bool
    {
        if (!\is_bool($bool)) {
            $bool = null;

            return false;
        }

        return true;
    }

    /**
     * @param mixed  $group
     * @param object $semantics
     * @param bool   $flatten
     */
    public function validateGroup(&$group, $semantics, $flatten = true): void
    {
        $isSubContent = isset($semantics->isSubContent) && true === $semantics->isSubContent;
        $flattened = 1 === \count($semantics->fields ?? []) && $flatten && !$isSubContent;

        if (!$flattened && !\is_object($group)) {
            $group = null;

            return;
        }

        parent::validateGroup($group, $semantics, $flatten);
    }

    /**
     * @param mixed $value
     * @param object $semantics
     */
    public function validateLibrary(&$value, $semantics): void
    {
        if (\is_object($value) && isset($value->params) && !\is_object($value->params)) {
            $value = null;

            return;
        }

        parent::validateLibrary($value, $semantics);
    }

    /**
     * @param mixed $metadata
     * @return array<string, mixed>
     */
    public function validateMetadata($metadata): array
    {
        return MetadataSanitizer::sanitize(parent::validateMetadata($metadata));
    }
}
