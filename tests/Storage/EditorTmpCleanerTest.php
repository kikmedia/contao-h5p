<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Tests\Storage;

use Kikmedia\ContaoH5pBundle\H5p\ContaoFileStorage;
use Kikmedia\ContaoH5pBundle\Storage\EditorTmpCleaner;
use Kikmedia\ContaoH5pBundle\Storage\StoragePaths;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;

final class EditorTmpCleanerTest extends TestCase
{
    private const NOW = 2_000_000_000;

    private string $root;

    private string $outside;

    private StoragePaths $paths;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/h5p-cleaner-'.bin2hex(random_bytes(4));
        $this->outside = sys_get_temp_dir().'/h5p-outside-'.bin2hex(random_bytes(4));
        $this->paths = new StoragePaths($this->root);
        mkdir($this->outside, 0o750, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove([$this->root, $this->outside]);
    }

    public function testRemovesOldFilesAndKeepsYoungOnes(): void
    {
        $old = $this->file('editor/images/image-alt.png', self::NOW - 25 * 3600);
        $young = $this->file('editor/images/image-jung.png', self::NOW - 3600);

        $removed = $this->cleaner()->purge(self::NOW);

        $this->assertSame(1, $removed);
        $this->assertFileDoesNotExist($old);
        $this->assertFileExists($young);
    }

    public function testRemovesEmptyOldFoldersButKeepsTheEditorFolder(): void
    {
        $this->file('editor/videos/video-alt.mp4', self::NOW - 30 * 3600);
        touch($this->root.'/editor/videos', self::NOW - 30 * 3600);

        $this->cleaner()->purge(self::NOW);

        $this->assertDirectoryDoesNotExist($this->root.'/editor/videos');
        $this->assertDirectoryExists($this->root.'/editor');
    }

    public function testLeavesSavedContentAndOtherFoldersAlone(): void
    {
        $content = $this->file('content/7/images/image-alt.png', self::NOW - 100 * 3600);
        $library = $this->file('libraries/H5P.Image-1.1/library.json', self::NOW - 100 * 3600);
        $import = $this->file('tmp/h5p-abc/h5p.json', self::NOW - 100 * 3600);

        $this->cleaner()->purge(self::NOW);

        $this->assertFileExists($content);
        $this->assertFileExists($library);
        $this->assertFileExists($import);
    }

    public function testDoesNotFollowSymlinks(): void
    {
        $target = $this->outside.'/wichtig.txt';
        file_put_contents($target, 'x');
        touch($target, self::NOW - 100 * 3600);
        $this->file('editor/images/.keep', self::NOW);
        symlink($target, $this->root.'/editor/images/link.png');
        symlink($this->outside, $this->root.'/editor/ordner');

        $this->cleaner()->purge(self::NOW);

        $this->assertFileExists($target);
        $this->assertTrue(is_link($this->root.'/editor/images/link.png'));
        $this->assertTrue(is_link($this->root.'/editor/ordner'));
    }

    public function testIgnoresEditorFolderThatIsASymlink(): void
    {
        $target = $this->outside.'/images/image-alt.png';
        mkdir(\dirname($target), 0o750, true);
        file_put_contents($target, 'x');
        touch($target, self::NOW - 100 * 3600);
        mkdir($this->root, 0o750, true);
        symlink($this->outside, $this->root.'/editor');

        $this->assertSame(0, $this->cleaner()->purge(self::NOW));
        $this->assertFileExists($target);
    }

    public function testDoesNothingWithoutEditorFolder(): void
    {
        $this->assertSame(0, $this->cleaner()->purge(self::NOW));
    }

    public function testSavingAfterCleanupDoesNotFailAndCreatesNoBrokenFile(): void
    {
        $this->file('editor/images/image-alt.png', self::NOW - 25 * 3600);
        $this->cleaner()->purge(self::NOW);

        // Ein Editor, der länger als die Frist offen war, speichert danach.
        (new ContaoFileStorage($this->paths))->cloneContentFile('images/image-alt.png', 'editor', 9);

        $this->assertFileDoesNotExist($this->root.'/content/9/images/image-alt.png');
    }

    public function testCopiedContentFileSurvivesCleanupOfItsSource(): void
    {
        $this->file('editor/images/image-gespeichert.png', self::NOW - 1800);
        (new ContaoFileStorage($this->paths))->cloneContentFile('images/image-gespeichert.png', 'editor', 9);
        $copy = $this->root.'/content/9/images/image-gespeichert.png';
        touch($this->root.'/editor/images/image-gespeichert.png', self::NOW - 48 * 3600);

        $this->cleaner()->purge(self::NOW);

        $this->assertFileExists($copy);
    }

    private function cleaner(): EditorTmpCleaner
    {
        return new EditorTmpCleaner($this->paths, new NullLogger());
    }

    private function file(string $relative, int $mtime): string
    {
        $path = $this->root.'/'.$relative;
        (new Filesystem())->mkdir(\dirname($path), 0o750);
        file_put_contents($path, 'x');
        touch($path, $mtime);

        return $path;
    }
}
