<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Tests\Editor;

use Contao\CoreBundle\Framework\Adapter;
use Contao\CoreBundle\Framework\ContaoFramework;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Kikmedia\ContaoH5pBundle\Editor\ContentEditorStorage;
use Kikmedia\ContaoH5pBundle\Editor\InvalidContentException;
use Kikmedia\ContaoH5pBundle\Event\ContentSavedEvent;
use Kikmedia\ContaoH5pBundle\EventListener\OfflineVersionListener;
use Kikmedia\ContaoH5pBundle\H5p\ContaoH5pFramework;
use Kikmedia\ContaoH5pBundle\H5p\ContentFilter;
use Kikmedia\ContaoH5pBundle\H5p\EmbedHost;
use Kikmedia\ContaoH5pBundle\H5p\H5pFactory;
use Kikmedia\ContaoH5pBundle\H5p\H5pUrls;
use Kikmedia\ContaoH5pBundle\Repository\H5pRepository;
use Kikmedia\ContaoH5pBundle\Storage\StoragePaths;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

final class ContentEditorStorageTest extends TestCase
{
    private Connection $db;

    private string $root;

    /**
     * @var list<ContentSavedEvent>
     */
    private array $events = [];

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/h5p-ces-'.bin2hex(random_bytes(4));
        $this->db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->db->executeStatement("CREATE TABLE tl_h5p_library (id INTEGER PRIMARY KEY, tstamp INTEGER DEFAULT 0, title TEXT, machineName TEXT, majorVersion INTEGER, minorVersion INTEGER, patchVersion INTEGER, runnable INTEGER, restricted INTEGER DEFAULT 0, fullscreen INTEGER DEFAULT 0, embedTypes TEXT DEFAULT '', preloadedJs TEXT DEFAULT '', preloadedCss TEXT DEFAULT '', dropLibraryCss TEXT DEFAULT '', semantics TEXT DEFAULT '', tutorialUrl TEXT DEFAULT '', hasIcon INTEGER DEFAULT 0, addTo TEXT, metadataSettings TEXT)");
        $this->db->executeStatement('CREATE TABLE tl_h5p_library_dependency (id INTEGER PRIMARY KEY, libraryId INTEGER, requiredLibraryId INTEGER, dependencyType TEXT)');
        $this->db->executeStatement("CREATE TABLE tl_h5p_content (id INTEGER PRIMARY KEY, tstamp INTEGER, createdAt INTEGER, author INTEGER, title TEXT, slug TEXT DEFAULT '', libraryId INTEGER, parameters TEXT, filtered TEXT, metadata TEXT, embedType TEXT, language TEXT, showFrame INTEGER DEFAULT 0, showCopyright INTEGER DEFAULT 1, published INTEGER DEFAULT 0, offlineVersion INTEGER DEFAULT 0)");
        $this->db->executeStatement('CREATE TABLE tl_h5p_content_library (id INTEGER PRIMARY KEY, contentId INTEGER, libraryId INTEGER, dependencyType TEXT, weight INTEGER, dropCss INTEGER)');
        $this->db->executeStatement('CREATE TABLE tl_h5p_option (name TEXT PRIMARY KEY, value TEXT)');
        $this->db->executeStatement('CREATE TABLE tl_content (id INTEGER PRIMARY KEY, type TEXT, h5pContent INTEGER)');

        $semantics = json_encode([
            ['name' => 'question', 'type' => 'text', 'widget' => 'html', 'tags' => ['p', 'strong']],
            ['name' => 'correct', 'type' => 'select', 'options' => [['value' => 'true', 'label' => 'Wahr'], ['value' => 'false', 'label' => 'Falsch']]],
            ['name' => 'behaviour', 'type' => 'group', 'fields' => [
                ['name' => 'enableRetry', 'type' => 'boolean'],
                ['name' => 'confirm', 'type' => 'boolean'],
            ]],
        ], JSON_THROW_ON_ERROR);

        $this->db->insert('tl_h5p_library', ['id' => 1, 'title' => 'True/False Question', 'machineName' => 'H5P.TrueFalse', 'majorVersion' => 1, 'minorVersion' => 8, 'patchVersion' => 3, 'runnable' => 1, 'semantics' => $semantics]);
        $this->db->insert('tl_h5p_library', ['id' => 2, 'title' => 'Joubel UI', 'machineName' => 'H5P.JoubelUI', 'majorVersion' => 1, 'minorVersion' => 3, 'patchVersion' => 0, 'runnable' => 0]);
        $this->db->insert('tl_h5p_library', ['id' => 3, 'title' => 'True/False Question', 'machineName' => 'H5P.TrueFalse', 'majorVersion' => 1, 'minorVersion' => 7, 'patchVersion' => 0, 'runnable' => 1, 'semantics' => $semantics]);
        $this->db->insert('tl_h5p_library_dependency', ['libraryId' => 1, 'requiredLibraryId' => 2, 'dependencyType' => 'preloaded']);

        $fs = new Filesystem();
        $fs->dumpFile($this->root.'/libraries/H5P.TrueFalse-1.8/language/de.json', '{"semantics":[]}');
        $fs->dumpFile($this->root.'/libraries/H5P.TrueFalse-1.8/language/fr.json', '{"semantics":[]}');
        $fs->dumpFile($this->root.'/libraries/H5P.TrueFalse-1.8/language/.de.json', 'x');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    public function testCreatesValidatedContent(): void
    {
        $id = $this->storage()->saveContent(
            null,
            'H5P.TrueFalse 1.8',
            json_encode(['question' => '<p onclick="x()">Ist das <script>alert(1)</script><strong>so</strong>?</p>', 'correct' => 'maybe', 'behaviour' => ['enableRetry' => '<img src=x>', 'confirm' => true]], JSON_THROW_ON_ERROR),
            ['title' => 'Quiz', 'source' => 'javascript:alert(1)', 'license' => 'U'],
            'Quiz {{date}} <b>',
        );

        $row = $this->db->fetchAssociative('SELECT * FROM tl_h5p_content WHERE id = ?', [$id]);
        $params = json_decode((string) $row['parameters'], true);
        $metadata = json_decode((string) $row['metadata'], true);

        $this->assertSame('Quiz &#123;&#123;date&#125;&#125; &lt;b&gt;', $row['title']);
        $this->assertSame(1, (int) $row['libraryId']);
        $this->assertSame(0, (int) $row['published']);
        $this->assertStringNotContainsString('onclick', $params['question']);
        $this->assertStringNotContainsString('<script', $params['question']);
        $this->assertStringContainsString('<strong>so</strong>', $params['question']);
        $this->assertSame('true', $params['correct']);
        $this->assertArrayNotHasKey('enableRetry', $params['behaviour']);
        $this->assertTrue($params['behaviour']['confirm']);
        $this->assertArrayNotHasKey('source', $metadata);
        $this->assertNotEmpty($row['filtered']);
        $this->assertSame(2, (int) $this->db->fetchOne('SELECT COUNT(*) FROM tl_h5p_content_library WHERE contentId = ?', [$id]));
        $this->assertEquals([new ContentSavedEvent($id, true)], $this->events);
    }

    public function testUpdatesExistingContentAndRaisesOfflineVersion(): void
    {
        $storage = $this->storage();
        $id = $storage->saveContent(null, 'H5P.TrueFalse 1.8', '{"question":"<p>A</p>"}', [], 'A');
        $this->db->update('tl_h5p_content', ['published' => 1], ['id' => $id]);

        $this->assertSame($id, $storage->saveContent($id, 'H5P.TrueFalse 1.8', '{"question":"<p>B</p>"}', [], 'B'));

        $row = $this->db->fetchAssociative('SELECT * FROM tl_h5p_content WHERE id = ?', [$id]);
        $this->assertSame('B', $row['title']);
        $this->assertSame(1, (int) $row['published']);
        $this->assertSame(2, (int) $row['offlineVersion']);
        $this->assertStringContainsString('B', (string) $row['filtered']);
        $this->assertSame(2, (int) $this->db->fetchOne('SELECT COUNT(*) FROM tl_h5p_content_library WHERE contentId = ?', [$id]));
        $this->assertFalse($this->events[1]->created);
    }

    #[DataProvider('invalidContent')]
    public function testRejectsInvalidContent(string $library, string $parameters): void
    {
        $this->expectException(InvalidContentException::class);

        try {
            $this->storage()->saveContent(null, $library, $parameters, [], 'X');
        } finally {
            $this->assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM tl_h5p_content'));
            $this->assertSame([], $this->events);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidContent(): iterable
    {
        yield 'unbekannte Bibliothek' => ['H5P.Evil 1.0', '{}'];
        yield 'nicht ausführbar' => ['H5P.JoubelUI 1.3', '{}'];
        yield 'kaputter Name' => ['../x 1.0', '{}'];
        yield 'kein JSON' => ['H5P.TrueFalse 1.8', '{'];
        yield 'kein Objekt' => ['H5P.TrueFalse 1.8', '"<img src=x>"'];
        yield 'Liste' => ['H5P.TrueFalse 1.8', '[1]'];
    }

    public function testRejectsUnknownContentId(): void
    {
        $this->expectException(InvalidContentException::class);
        $this->storage()->saveContent(99, 'H5P.TrueFalse 1.8', '{}', [], 'X');
    }

    public function testLoadsContentForEditor(): void
    {
        $storage = $this->storage();
        $id = $storage->saveContent(null, 'H5P.TrueFalse 1.8', '{"question":"<p>A</p>"}', ['title' => 'T', 'defaultLanguage' => 'de'], 'Quiz <b> & "x"');

        $content = $storage->loadContent($id);

        $this->assertSame('H5P.TrueFalse 1.8', $content['library']);
        $this->assertSame('Quiz <b> & "x"', $content['title']);
        $this->assertSame(['question' => '<p>A</p>'], json_decode($content['parameters'], true));
        $this->assertSame('de', $content['metadata']['defaultLanguage']);
        $this->assertNull($storage->loadContent(77));
    }

    public function testDropsInvalidLanguageFromLoadedMetadata(): void
    {
        $storage = $this->storage();
        $id = $storage->saveContent(null, 'H5P.TrueFalse 1.8', '{}', [], 'T');
        $this->db->update('tl_h5p_content', ['metadata' => '{"defaultLanguage":"de\"><script>alert(1)</script>"}'], ['id' => $id]);

        $this->assertArrayNotHasKey('defaultLanguage', $storage->loadContent($id)['metadata']);
    }

    public function testListsLatestRunnableLibraries(): void
    {
        $libraries = $this->storage()->loadLibraries();

        $this->assertCount(1, $libraries);
        $this->assertSame('H5P.TrueFalse', $libraries[0]['machineName']);
        $this->assertSame(8, $libraries[0]['minorVersion']);
    }

    public function testLoadsSingleLibraryEvenIfNotRunnable(): void
    {
        $storage = $this->storage();

        $this->assertSame('H5P.JoubelUI', $storage->loadLibrary('H5P.JoubelUI', 1, 3)['machineName'] ?? null);
        $this->assertSame(7, $storage->loadLibrary('H5P.TrueFalse', 1, 7)['minorVersion'] ?? null);
        $this->assertNull($storage->loadLibrary('H5P.JoubelUI', 1, 4));
    }

    public function testLoadsLanguages(): void
    {
        $storage = $this->storage();

        $this->assertSame('{"semantics":[]}', $storage->loadLanguage('H5P.TrueFalse', 1, 8, 'de'));
        $this->assertNull($storage->loadLanguage('H5P.TrueFalse', 1, 8, '../../x'));
        $this->assertNull($storage->loadLanguage('../H5P.TrueFalse', 1, 8, 'de'));
        $this->assertNull($storage->loadLanguage('H5P.TrueFalse', 1, 8, 'it'));
        $this->assertSame(['de', 'fr'], $storage->loadLanguages('H5P.TrueFalse', 1, 8));
        $this->assertSame([], $storage->loadLanguages('H5P.Missing', 1, 0));
    }

    public function testDeletesContent(): void
    {
        $storage = $this->storage();
        $id = $storage->saveContent(null, 'H5P.TrueFalse 1.8', '{}', [], 'T');
        (new Filesystem())->dumpFile($this->root.'/content/'.$id.'/images/a.png', 'x');

        $storage->deleteContent($id);

        $this->assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM tl_h5p_content'));
        $this->assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM tl_h5p_content_library'));
        $this->assertDirectoryDoesNotExist($this->root.'/content/'.$id);
    }

    public function testKeepsContentUsedByElements(): void
    {
        $storage = $this->storage();
        $id = $storage->saveContent(null, 'H5P.TrueFalse 1.8', '{}', [], 'T');
        $this->db->insert('tl_content', ['type' => 'h5p', 'h5pContent' => $id]);

        $this->expectException(InvalidContentException::class);
        $storage->deleteContent($id);
    }

    private function storage(): ContentEditorStorage
    {
        $repository = new H5pRepository($this->db);
        $paths = new StoragePaths($this->root);

        $config = $this->createStub(Adapter::class);
        $config->method('__call')->willReturn('h5p.example.org');
        $contao = $this->createStub(ContaoFramework::class);
        $contao->method('getAdapter')->willReturn($config);

        $routes = new RouteCollection();
        $routes->add('contao_h5p_files', new Route('/_h5p/files/{path}', requirements: ['path' => '.+']));
        $urls = new H5pUrls(new UrlGenerator($routes, new RequestContext()), new EmbedHost($contao));

        $framework = new ContaoH5pFramework($repository, $paths, $this->createStub(Security::class), $urls);
        $factory = new H5pFactory($framework, $paths, $urls, 1024 * 1024);

        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(ContentSavedEvent::class, new OfflineVersionListener($repository));
        $dispatcher->addListener(ContentSavedEvent::class, function (ContentSavedEvent $event): void {
            $this->events[] = $event;
        });

        return new ContentEditorStorage($factory, new ContentFilter($factory), $repository, $paths, $dispatcher);
    }
}
