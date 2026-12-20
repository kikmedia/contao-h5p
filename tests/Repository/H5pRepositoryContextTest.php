<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Tests\Repository;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Kikmedia\ContaoH5pBundle\Repository\H5pRepository;
use PHPUnit\Framework\TestCase;

final class H5pRepositoryContextTest extends TestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        $this->db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->db->executeStatement("CREATE TABLE tl_page (id INTEGER PRIMARY KEY, pid INTEGER, type TEXT, published INTEGER, start TEXT DEFAULT '', stop TEXT DEFAULT '', protected INTEGER DEFAULT 0)");
        $this->db->executeStatement("CREATE TABLE tl_article (id INTEGER PRIMARY KEY, pid INTEGER, published INTEGER, start TEXT DEFAULT '', stop TEXT DEFAULT '', protected INTEGER DEFAULT 0)");
        $this->db->executeStatement("CREATE TABLE tl_content (id INTEGER PRIMARY KEY, pid INTEGER, ptable TEXT, type TEXT, h5pContent INTEGER, invisible INTEGER DEFAULT 0, start TEXT DEFAULT '', stop TEXT DEFAULT '', protected INTEGER DEFAULT 0)");

        $this->db->insert('tl_page', ['id' => 1, 'pid' => 0, 'type' => 'root', 'published' => 1]);
        $this->db->insert('tl_page', ['id' => 2, 'pid' => 1, 'type' => 'regular', 'published' => 1]);
        $this->db->insert('tl_page', ['id' => 3, 'pid' => 2, 'type' => 'regular', 'published' => 1]);
        $this->db->insert('tl_article', ['id' => 10, 'pid' => 3, 'published' => 1]);
        $this->db->insert('tl_content', ['id' => 100, 'pid' => 10, 'ptable' => 'tl_article', 'type' => 'h5p', 'h5pContent' => 5]);
    }

    public function testPublicElement(): void
    {
        $context = $this->repository()->findElementContext(100);

        $this->assertTrue($context['visible']);
        $this->assertFalse($context['restricted']);
        $this->assertSame(['restricted' => false, 'public' => true], $this->repository()->findContentUsage(5));
    }

    public function testProtectionInheritedFromParentPage(): void
    {
        $this->db->update('tl_page', ['protected' => 1], ['id' => 2]);

        $this->assertTrue($this->repository()->findElementContext(100)['restricted']);
        $this->assertSame(['restricted' => true, 'public' => false], $this->repository()->findContentUsage(5));
    }

    public function testContentInPublicAndProtectedElement(): void
    {
        $this->db->insert('tl_content', ['id' => 101, 'pid' => 10, 'ptable' => 'tl_article', 'type' => 'h5p', 'h5pContent' => 5, 'protected' => 1]);
        $this->assertSame(['restricted' => true, 'public' => true], $this->repository()->findContentUsage(5));

        $this->db->update('tl_content', ['invisible' => 1], ['id' => 100]);
        $this->assertSame(['restricted' => true, 'public' => false], $this->repository()->findContentUsage(5));
    }

    public function testUnusedContentIsNotPublic(): void
    {
        $this->assertSame(['restricted' => false, 'public' => false], $this->repository()->findContentUsage(99));
    }

    public function testProtectedArticle(): void
    {
        $this->db->update('tl_article', ['protected' => 1], ['id' => 10]);

        $this->assertTrue($this->repository()->findElementContext(100)['restricted']);
    }

    public function testUnpublishedParentPageHidesElement(): void
    {
        $this->db->update('tl_page', ['published' => 0], ['id' => 2]);

        $this->assertFalse($this->repository()->findElementContext(100)['visible']);
    }

    public function testExpiredArticleHidesElement(): void
    {
        $this->db->update('tl_article', ['stop' => (string) (time() - 10)], ['id' => 10]);

        $this->assertFalse($this->repository()->findElementContext(100)['visible']);
    }

    public function testElementOutsideArticleCountsAsRestricted(): void
    {
        $this->db->insert('tl_content', ['id' => 101, 'pid' => 7, 'ptable' => 'tl_news', 'type' => 'h5p', 'h5pContent' => 6]);

        $this->assertTrue($this->repository()->findElementContext(101)['restricted']);
    }

    public function testMissingRootHidesElement(): void
    {
        $this->db->update('tl_page', ['pid' => 99, 'type' => 'regular'], ['id' => 1]);

        $context = $this->repository()->findElementContext(100);
        $this->assertFalse($context['visible']);
        $this->assertTrue($context['restricted']);
    }

    private function repository(): H5pRepository
    {
        return new H5pRepository($this->db);
    }
}
