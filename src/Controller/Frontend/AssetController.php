<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Controller\Frontend;

use Kikmedia\ContaoH5pBundle\H5p\PlayerBuilder;
use Kikmedia\ContaoH5pBundle\H5p\PlayerStylesheets;
use Kikmedia\ContaoH5pBundle\Repository\H5pRepository;
use Kikmedia\ContaoH5pBundle\Security\ContentAccessToken;
use Kikmedia\ContaoH5pBundle\Security\ExpiredAccessException;
use Kikmedia\ContaoH5pBundle\Security\PlayerContentSecurityPolicy;
use Kikmedia\ContaoH5pBundle\Storage\StoragePaths;
use Kikmedia\ContaoH5pBundle\Storage\UnsafePathException;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\GoneHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class AssetController
{
    /**
     * @var array<string, array{0: string, 1: bool}> Endung => [Content-Type, als Download]
     */
    private const TYPES = [
        'js' => ['text/javascript; charset=utf-8', false],
        'css' => ['text/css; charset=utf-8', false],
        'json' => ['application/json', false],
        'png' => ['image/png', false],
        'jpg' => ['image/jpeg', false],
        'jpeg' => ['image/jpeg', false],
        'gif' => ['image/gif', false],
        'bmp' => ['image/bmp', false],
        'webp' => ['image/webp', false],
        'svg' => ['image/svg+xml', false],
        'woff' => ['font/woff', false],
        'woff2' => ['font/woff2', false],
        'ttf' => ['font/ttf', false],
        'otf' => ['font/otf', false],
        'eot' => ['application/vnd.ms-fontobject', false],
        'mp3' => ['audio/mpeg', false],
        'm4a' => ['audio/mp4', false],
        'wav' => ['audio/wav', false],
        'ogg' => ['audio/ogg', false],
        'mp4' => ['video/mp4', false],
        'webm' => ['video/webm', false],
        'vtt' => ['text/vtt; charset=utf-8', false],
        'webvtt' => ['text/vtt; charset=utf-8', false],
        'gltf' => ['model/gltf+json', false],
        'glb' => ['model/gltf-binary', false],
        'txt' => ['text/plain; charset=utf-8', true],
        'csv' => ['text/plain; charset=utf-8', true],
        'md' => ['text/plain; charset=utf-8', true],
        'xml' => ['text/plain; charset=utf-8', true],
        'pdf' => ['application/pdf', true],
        'doc' => ['application/octet-stream', true],
        'docx' => ['application/octet-stream', true],
        'xls' => ['application/octet-stream', true],
        'xlsx' => ['application/octet-stream', true],
        'ppt' => ['application/octet-stream', true],
        'pptx' => ['application/octet-stream', true],
        'odt' => ['application/octet-stream', true],
        'ods' => ['application/octet-stream', true],
        'odp' => ['application/octet-stream', true],
        'rtf' => ['application/octet-stream', true],
    ];

    private const CORE_DIRS = ['js', 'styles', 'fonts', 'images'];

    private const SCRIPTS = ['h5p-boot.js', 'h5p-storage.js', 'h5p-results.js', 'h5p-clear.js'];

    public function __construct(
        private readonly StoragePaths $paths,
        private readonly H5pRepository $repository,
        private readonly ContentAccessToken $accessToken,
        private readonly PlayerContentSecurityPolicy $csp,
        private readonly PlayerStylesheets $stylesheets,
    ) {
    }

    public function files(Request $request, string $path): BinaryFileResponse
    {
        $parts = explode('/', $path, 3);

        if (3 !== \count($parts)) {
            throw new NotFoundHttpException();
        }

        [$area, $first, $rest] = $parts;

        if ('libraries' === $area) {
            if (1 !== preg_match('/^[A-Za-z0-9.\-_]+-\d+\.\d+$/', $first)) {
                throw new NotFoundHttpException();
            }

            $file = $this->resolve($this->paths->resolve($this->paths->libraries(), $first), $rest);

            $response = $this->respond($file, true);
            $response->setPublic();
            $response->setMaxAge(31536000);
            $response->headers->addCacheControlDirective('immutable');

            return $response;
        }

        if ('content' !== $area || 1 !== preg_match('/^\d{1,10}$/', $first)) {
            throw new NotFoundHttpException();
        }

        $contentId = (int) $first;
        $content = $this->repository->findContentWithLibrary($contentId);

        if (null === $content || !$content['published']) {
            throw new GoneHttpException();
        }

        $usage = $this->repository->findContentUsage($contentId);

        if (!$this->accessToken->isValid($request, $contentId, $usage['public'])) {
            throw $this->accessToken->isExpired($request, $contentId) ? new ExpiredAccessException() : new AccessDeniedHttpException();
        }

        $noStore = $usage['restricted'] && !$this->accessToken->allowsOffline($request, $contentId);

        $file = $this->resolve($this->paths->contentDir($contentId), $rest);
        $response = $this->respond($file, false);

        $response->setPrivate();

        if ($noStore) {
            $response->headers->addCacheControlDirective('no-store');
        } else {
            $response->headers->addCacheControlDirective('no-cache');
            $response->isNotModified($request);
        }

        return $response;
    }

    public function core(string $path): BinaryFileResponse
    {
        [$dir] = explode('/', $path, 2);

        if (!\in_array($dir, self::CORE_DIRS, true)) {
            throw new NotFoundHttpException();
        }

        $base = PlayerBuilder::coreDir();
        $file = Path::canonicalize(Path::join($base, $path));

        if (!Path::isBasePath($base.'/'.$dir, $file) || !is_file($file)) {
            throw new NotFoundHttpException();
        }

        $response = $this->respond($file, true);
        $response->setPublic();
        $response->setMaxAge(86400);

        return $response;
    }

    public function script(string $file): BinaryFileResponse
    {
        if (!\in_array($file, self::SCRIPTS, true)) {
            throw new NotFoundHttpException();
        }

        $response = $this->respond(\dirname(__DIR__, 3).'/public/'.$file, true);
        $response->setPublic();
        $response->setMaxAge(3600);

        return $response;
    }

    public function style(string $name): BinaryFileResponse
    {
        $file = $this->stylesheets->path($name);

        if (null === $file) {
            throw new NotFoundHttpException();
        }

        $response = $this->respond($file, true);
        $response->setPublic();
        $response->setMaxAge(3600);

        return $response;
    }

    private function resolve(string $base, string $relative): string
    {
        try {
            $file = $this->paths->resolve($base, $relative);
        } catch (UnsafePathException) {
            throw new NotFoundHttpException();
        }

        if (!is_file($file) || is_link($file) || 1 === preg_match('#(^|/)[._]#', $relative)) {
            throw new NotFoundHttpException();
        }

        return $file;
    }

    private function respond(string $file, bool $isLibrary): BinaryFileResponse
    {
        $extension = Path::getExtension($file, true);

        if (!isset(self::TYPES[$extension])) {
            throw new NotFoundHttpException();
        }

        if (!$isLibrary && \in_array($extension, ['js', 'css', 'svg'], true)) {
            throw new NotFoundHttpException();
        }

        [$type, $download] = self::TYPES[$extension];

        $response = new BinaryFileResponse($file, 200, [], false, null, false, true);
        $response->headers->set('Content-Type', $type);

        $this->csp->applyToFile($response);

        if ($download) {
            $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, basename($file));
        }

        return $response;
    }
}
