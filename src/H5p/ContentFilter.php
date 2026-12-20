<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\H5p;

/**
 * Nachbau von H5PCore::filterParameters() (h5p-core 1.28) mit ContentValidator. Bei Updates abgleichen.
 */
final class ContentFilter
{
    public function __construct(private readonly H5pFactory $factory)
    {
    }

    /**
     * @param array<string, mixed> $content
     */
    public function filter(array &$content): string|null
    {
        if (!empty($content['filtered'])) {
            return (string) $content['filtered'];
        }

        if (!isset($content['library'], $content['params'])) {
            return null;
        }

        $core = $this->factory->core();
        $framework = $this->factory->framework();
        $validator = new ContentValidator($framework, $core);

        $params = (object) [
            'library' => \H5PCore::libraryToString($content['library']),
            'params' => json_decode((string) $content['params'], false, 512),
        ];

        if (!\is_object($params->params)) {
            return null;
        }

        $validator->validateLibrary($params, (object) ['options' => [$params->library]]);

        if (!\is_object($params) || !isset($params->params) || !\is_object($params->params)) {
            return null;
        }

        foreach ($framework->loadAddons() as $addon) {
            $addTo = json_decode((string) ($addon['addTo'] ?? ''), false);

            foreach ($addTo->content->types ?? [] as $type) {
                if (isset($type->text->regex) && \is_string($type->text->regex) && self::textMatches($params->params, $type->text->regex)) {
                    $validator->addon($addon);
                    break;
                }
            }
        }

        $filtered = json_encode($params->params, JSON_THROW_ON_ERROR);
        $content['dependencies'] = $validator->getDependencies();

        if (!empty($content['id'])) {
            $contentId = (int) $content['id'];
            $framework->deleteLibraryUsage($contentId);
            $framework->saveLibraryUsage($contentId, $content['dependencies']);

            if (empty($content['slug'])) {
                $content['slug'] = $this->slug((string) ($content['title'] ?? ''));
            }

            $framework->updateContentFields($contentId, ['filtered' => $filtered, 'slug' => $content['slug']]);
        }

        $content['filtered'] = $filtered;

        return $filtered;
    }

    private static function textMatches(mixed $params, string $pattern): bool
    {
        if (\is_string($params)) {
            return 1 === @preg_match($pattern, $params);
        }

        if (\is_array($params) || \is_object($params)) {
            foreach ((array) $params as $value) {
                if (self::textMatches($value, $pattern)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function slug(string $title): string
    {
        $slug = \H5PCore::slugify(ContentTitle::decode($title)) ?: 'h5p';
        $framework = $this->factory->framework();

        for ($i = 0; $i < 1000 && !$framework->isContentSlugAvailable($slug); ++$i) {
            $slug = 1 === preg_match('/^(.+-)(\d+)$/', $slug, $m) ? $m[1].((int) $m[2] + 1) : $slug.'-2';
        }

        return $slug;
    }
}
