<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Tests\Storage;

use Kikmedia\ContaoH5pBundle\Editor\EditorFile;
use Kikmedia\ContaoH5pBundle\Editor\FileTooLargeException;
use Kikmedia\ContaoH5pBundle\H5p\ContaoFileStorage;
use Kikmedia\ContaoH5pBundle\Storage\StoragePaths;
use Kikmedia\ContaoH5pBundle\Storage\UnsafePathException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class ContaoFileStorageEditorTest extends TestCase
{
    private string $root;

    private string $upload;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/h5p-editor-'.bin2hex(random_bytes(4));
        $this->upload = sys_get_temp_dir().'/h5p-upload-'.bin2hex(random_bytes(4));
        file_put_contents($this->upload, str_repeat('x', 50));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove([$this->root, $this->upload]);
    }

    public function testSavesUploadIntoEditorTmp(): void
    {
        $paths = new StoragePaths($this->root);
        $storage = new ContaoFileStorage($paths);

        $relative = $storage->saveFile(new EditorFile('image', 'image-abc.png', $this->upload, 100), 0);

        $this->assertSame('images/image-abc.png', $relative);
        $this->assertSame(50, filesize($paths->editorTmp().'/images/image-abc.png'));
    }

    public function testSavesUploadIntoContentDir(): void
    {
        $paths = new StoragePaths($this->root);
        (new ContaoFileStorage($paths))->saveFile(new EditorFile('video', 'video-abc.mp4', $this->upload, 100), 7);

        $this->assertFileExists($paths->contentDir(7).'/videos/video-abc.mp4');
    }

    public function testStopsWhenFileIsLargerThanAllowed(): void
    {
        $paths = new StoragePaths($this->root);

        try {
            (new ContaoFileStorage($paths))->saveFile(new EditorFile('video', 'video-abc.mp4', $this->upload, 20), 0);
            $this->fail('Keine Ausnahme');
        } catch (FileTooLargeException) {
        }

        $this->assertFileDoesNotExist($paths->editorTmp().'/videos/video-abc.mp4');
    }

    public function testRejectsForeignObjects(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new ContaoFileStorage(new StoragePaths($this->root)))->saveFile((object) ['path' => '/etc/passwd'], 0);
    }

    public function testClonesFileFromEditorTmp(): void
    {
        $paths = new StoragePaths($this->root);
        $storage = new ContaoFileStorage($paths);
        $storage->saveFile(new EditorFile('image', 'image-abc.png', $this->upload, 100), 0);

        $storage->cloneContentFile('images/image-abc.png', 'editor', 3);

        $this->assertFileExists($paths->contentDir(3).'/images/image-abc.png');
    }

    public function testClonesFileFromOtherContent(): void
    {
        $paths = new StoragePaths($this->root);
        $storage = new ContaoFileStorage($paths);
        $storage->saveFile(new EditorFile('image', 'image-abc.png', $this->upload, 100), 2);

        $storage->cloneContentFile('images/image-abc.png', '2', 3);

        $this->assertFileExists($paths->contentDir(3).'/images/image-abc.png');
    }

    public function testCloneBlocksTraversal(): void
    {
        $paths = new StoragePaths($this->root);
        (new Filesystem())->dumpFile($paths->libraries().'/H5P.X-1.0/x.js', 'alert(1)');

        $this->expectException(UnsafePathException::class);
        (new ContaoFileStorage($paths))->cloneContentFile('../../libraries/H5P.X-1.0/x.js', 'editor', 3);
    }

    public function testCloneBlocksInvalidSource(): void
    {
        $this->expectException(UnsafePathException::class);
        (new ContaoFileStorage(new StoragePaths($this->root)))->cloneContentFile('images/a.png', '../1', 3);
    }

    public function testCloneSkipsDisallowedExtension(): void
    {
        $paths = new StoragePaths($this->root);
        (new Filesystem())->dumpFile($paths->editorTmp().'/files/a.php', '<?php');

        (new ContaoFileStorage($paths))->cloneContentFile('files/a.php', 'editor', 3);

        $this->assertFileDoesNotExist($paths->contentDir(3).'/files/a.php');
    }

    public function testCloneKeepsExistingTarget(): void
    {
        $paths = new StoragePaths($this->root);
        $fs = new Filesystem();
        $fs->dumpFile($paths->editorTmp().'/images/a.png', 'neu');
        $fs->dumpFile($paths->contentDir(3).'/images/a.png', 'alt');

        (new ContaoFileStorage($paths))->cloneContentFile('images/a.png', 'editor', 3);

        $this->assertSame('alt', file_get_contents($paths->contentDir(3).'/images/a.png'));
    }

    public function testMovesContentDirectoryIntoEditorTmp(): void
    {
        $paths = new StoragePaths($this->root);
        $storage = new ContaoFileStorage($paths);
        $tmp = $storage->getTmpPath();
        $fs = new Filesystem();
        $fs->dumpFile($tmp.'/content/content.json', '{}');
        $fs->dumpFile($tmp.'/content/images/a.png', 'png');

        $storage->moveContentDirectory($tmp);

        $this->assertFileExists($paths->editorTmp().'/images/a.png');
        $this->assertFileDoesNotExist($paths->editorTmp().'/content.json');
    }

    public function testMoveRejectsSourceOutsideTmp(): void
    {
        $this->expectException(UnsafePathException::class);
        (new ContaoFileStorage(new StoragePaths($this->root)))->moveContentDirectory('/etc');
    }

    public function testMeasuresContentSize(): void
    {
        $paths = new StoragePaths($this->root);
        $storage = new ContaoFileStorage($paths);
        $storage->saveFile(new EditorFile('image', 'image-a.png', $this->upload, 100), 4);
        $storage->saveFile(new EditorFile('audio', 'audio-a.mp3', $this->upload, 100), 4);

        $this->assertSame(100, $storage->contentSize(4));
        $this->assertSame(0, $storage->contentSize(5));
    }

    public function testEditorFileNameMustBeSafe(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new EditorFile('image', '../evil.png', $this->upload, 100);
    }

    public function testEditorFileTypeMustBeKnown(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new EditorFile('script', 'a.js', $this->upload, 100);
    }

    public function testEditorFileRejectsActiveContent(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new EditorFile('file', 'a.html', $this->upload, 100);
    }

    public function testCloneRejectsInvalidTarget(): void
    {
        $this->expectException(UnsafePathException::class);
        (new ContaoFileStorage(new StoragePaths($this->root)))->cloneContentFile('images/a.png', 'editor', 0);
    }

    public function testMoveSkipsActiveContent(): void
    {
        $paths = new StoragePaths($this->root);
        $storage = new ContaoFileStorage($paths);
        $tmp = $storage->getTmpPath();
        (new Filesystem())->dumpFile($tmp.'/content/x.html', '<script>');

        $storage->moveContentDirectory($tmp);

        $this->assertFileDoesNotExist($paths->editorTmp().'/x.html');
    }
}
