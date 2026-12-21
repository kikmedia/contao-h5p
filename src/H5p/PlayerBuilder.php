<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\H5p;

use Kikmedia\ContaoH5pBundle\Storage\StoragePaths;
use Symfony\Component\Filesystem\Path;

final class PlayerBuilder
{
    public const OFFLINE_EXTENSIONS = [
        'js', 'css', 'json', 'png', 'jpg', 'jpeg', 'gif', 'bmp', 'webp', 'svg',
        'woff', 'woff2', 'ttf', 'otf', 'eot', 'mp3', 'm4a', 'wav', 'ogg', 'mp4', 'webm', 'vtt', 'webvtt',
    ];

    public function __construct(
        private readonly H5pFactory $factory,
        private readonly H5pUrls $urls,
        private readonly StoragePaths $paths,
        private readonly ContentFilter $filter,
        private readonly PlayerStylesheets $stylesheets,
        private readonly string $userDataStorage,
    ) {
    }

    /**
     * @return array<string, mixed>|null null, wenn der Inhalt fehlt oder nicht geprüft werden kann
     */
    public function loadContent(int $contentId): array|null
    {
        $core = $this->factory->core();
        $content = $core->loadContent($contentId);

        if (null === $content) {
            return null;
        }

        $filtered = $this->filter->filter($content);

        if (null === $filtered) {
            return null;
        }

        $content['filtered'] = $filtered;

        return $content;
    }

    /**
     * @param array<string, mixed> $content
     * @return array{integration: array<string, mixed>, scripts: list<string>, styles: list<string>}
     */
    public function build(array $content, bool $showFrame, bool $showCopyright, string $manifestUrl, bool $restricted, bool $offline): array
    {
        $core = $this->factory->core();
        $contentId = (int) $content['id'];

        $dependencies = $core->loadContentDependencies($contentId, 'preloaded');
        $files = $core->getDependenciesFiles($dependencies);

        $coreScripts = array_map(fn (string $p): string => $this->urls->core($p).'?ver='.self::coreVersion(), \H5PCore::$scripts);
        $coreStyles = array_map(fn (string $p): string => $this->urls->core($p).'?ver='.self::coreVersion(), \H5PCore::$styles);

        // Antworten geschützter Inhalte werden nie gespeichert, auch wenn sie offline verfügbar sind.
        $storage = $restricted ? 'none' : $this->userDataStorage;
        $saveFreq = 'none' !== $storage ? 30 : false;

        $integration = [
            'baseUrl' => $this->urls->playerOrigin(),
            'url' => $this->urls->filesBase(),
            'urlLibraries' => $this->urls->filesBase().'/libraries',
            'postUserStatistics' => false,
            'ajax' => ['setFinished' => '', 'contentUserData' => ''],
            'saveFreq' => $saveFreq,
            'siteUrl' => $this->urls->playerOrigin(),
            'l10n' => ['H5P' => $core->getLocalization()],
            'hubIsEnabled' => false,
            'reportingIsEnabled' => false,
            'crossorigin' => null,
            'libraryConfig' => null,
            'pluginCacheBuster' => '',
            'libraryUrl' => $this->urls->coreScriptsBase(),
            'core' => ['scripts' => $coreScripts, 'styles' => $coreStyles],
            'contents' => [
                'cid-'.$contentId => [
                    'library' => \H5PCore::libraryToString($content['library']),
                    'jsonContent' => (string) $content['filtered'],
                    'fullScreen' => (string) (int) $content['library']['fullscreen'],
                    'exportUrl' => '',
                    'embedCode' => '',
                    'resizeCode' => '',
                    'mainId' => $contentId,
                    'url' => '',
                    'title' => ContentTitle::decode((string) $content['title']),
                    'contentUserData' => [],
                    'displayOptions' => [
                        'frame' => $showFrame,
                        'export' => false,
                        'embed' => false,
                        'copyright' => $showCopyright,
                        'icon' => false,
                        'copy' => false,
                    ],
                    'metadata' => MetadataSanitizer::sanitize($content['metadata'] ?? []),
                ],
            ],

            'contaoH5p' => [
                'storage' => $storage,
                'offline' => $offline,
                'contentId' => $contentId,
                'serviceWorker' => $offline ? $this->urls->route('contao_h5p_service_worker') : '',
                'manifest' => $offline ? $manifestUrl : '',
                'storageKey' => 'contao-h5p:'.$contentId.':'.substr(hash('sha256', (string) $content['filtered']), 0, 12),
            ],
        ];

        $scripts = array_merge(
            [$this->urls->script('h5p-boot.js')],
            $coreScripts,
            [$this->urls->script('h5p-storage.js'), $this->urls->script('h5p-results.js')],
            $core->getAssetsUrls($files['scripts']),
        );

        $styles = array_merge($coreStyles, $core->getAssetsUrls($files['styles']), $this->extraStyles());

        return ['integration' => $integration, 'scripts' => $scripts, 'styles' => $styles];
    }

    /**
     * @param array<string, mixed> $content
     * @return list<string>
     */
    public function offlineUrls(array $content, string $embedUrl): array
    {
        $built = $this->build($content, false, false, '', false, true);
        $urls = [$embedUrl, ...$built['scripts'], ...$built['styles']];

        foreach (['fonts', 'images'] as $dir) {
            foreach ($this->listFiles(self::coreDir().'/'.$dir) as $file) {
                $urls[] = $this->urls->core($dir.'/'.$file);
            }
        }

        foreach ($this->factory->core()->loadContentDependencies((int) $content['id'], 'preloaded') as $dependency) {
            $folder = \H5PCore::libraryToFolderName($dependency);

            foreach ($this->listFiles($this->paths->resolve($this->paths->libraries(), $folder)) as $file) {
                $urls[] = $this->urls->file('libraries/'.$folder.'/'.$file);
            }
        }

        foreach ($this->listFiles($this->paths->contentDir((int) $content['id'])) as $file) {
            $urls[] = $this->urls->file('content/'.$content['id'].'/'.$file);
        }

        return array_values(array_unique($urls));
    }

    /**
     * @return list<string>
     */
    private function extraStyles(): array
    {
        $urls = [];

        foreach (array_keys($this->stylesheets->all()) as $name) {
            $urls[] = $this->urls->route('contao_h5p_style', ['name' => $name]).'?ver='.$this->stylesheets->version($name);
        }

        return $urls;
    }

    public static function coreDir(): string
    {
        $file = (new \ReflectionClass(\H5PCore::class))->getFileName();

        if (false === $file) {
            throw new \LogicException('h5p-core nicht gefunden.');
        }

        return Path::canonicalize(\dirname($file));
    }

    private static function coreVersion(): string
    {
        return \H5PCore::$coreApi['majorVersion'].'.'.\H5PCore::$coreApi['minorVersion'];
    }

    /**
     * @return list<string> relative Pfade
     */
    private function listFiles(string $dir): array
    {
        if (!is_dir($dir)) {
            return [];
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $item) {
            if (!$item->isFile() || $item->isLink()) {
                continue;
            }

            $relative = Path::makeRelative($item->getPathname(), $dir);

            if (
                1 === preg_match('#(^|/)[._]#', $relative)
                || !\in_array(Path::getExtension($relative, true), self::OFFLINE_EXTENSIONS, true)
                || \in_array($relative, ['library.json', 'semantics.json', 'upgrades.js', 'presave.js'], true)
                || str_starts_with($relative, 'language/')
            ) {
                continue;
            }

            $files[] = $relative;
        }

        sort($files);

        return $files;
    }
}
