<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\CategoryController;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Request;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CategoryControllerTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /** @var string */
    private $sessionPath;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->exec('PRAGMA foreign_keys = ON');
        $this->applyCatalogMigration();

        $this->sessionPath = sys_get_temp_dir() . '/flight-category-test-' . bin2hex(random_bytes(8));
        $this->session = new Session([
            'test_mode' => true,
            'test_session_id' => bin2hex(random_bytes(16)),
            'save_path' => $this->sessionPath,
            'prefix' => 'test_',
            'auto_commit' => false,
        ]);
        $this->session->set('csrf_token', str_repeat('a', 64));
        $this->session->set('auth_role', 'manager');
    }

    protected function tearDown(): void
    {
        $this->session->clear();
        $this->session->commit();
        foreach (glob($this->sessionPath . '/test_*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->sessionPath)) {
            rmdir($this->sessionPath);
        }
    }

    public function testIndexSearchesCategoriesByName(): void
    {
        $this->db->runQuery('INSERT INTO categories (name) VALUES (?)', ['Boissons']);
        $this->db->runQuery('INSERT INTO categories (name) VALUES (?)', ['Bagages']);
        $app = $this->createApp('GET', ['q' => 'boi']);
        $renderedData = [];
        $app->expects($this->once())
            ->method('render')
            ->with(
                'categories/index',
                $this->callback(static function (array $data) use (&$renderedData): bool {
                    $renderedData = $data;
                    return true;
                })
            );

        $this->createController($app)->index();

        $this->assertSame('boi', $renderedData['search']);
        $this->assertCount(1, $renderedData['categories']);
        $this->assertSame('Boissons', $renderedData['categories'][0]->name);
    }

    public function testShowRendersAnExistingCategory(): void
    {
        $this->db->runQuery('INSERT INTO categories (name) VALUES (?)', ['Boissons']);
        $app = $this->createApp();
        $app->expects($this->once())
            ->method('render')
            ->with(
                'categories/show',
                $this->callback(static function (array $data): bool {
                    return $data['category']->name === 'Boissons';
                })
            );

        $this->createController($app)->show(1);
    }

    public function testCreateStoresAValidatedCategory(): void
    {
        $app = $this->createApp('POST', [], [
            'name' => '  Boissons  ',
            'csrf_token' => str_repeat('a', 64),
        ]);
        $app->expects($this->once())->method('redirect')->with('/categories');

        $this->createController($app)->create();

        $this->assertSame('Boissons', $this->db->fetchField('SELECT name FROM categories'));
    }

    public function testCreateRejectsAnEmptyCategoryName(): void
    {
        $app = $this->createApp('POST', [], [
            'name' => '   ',
            'csrf_token' => str_repeat('a', 64),
        ]);
        $app->expects($this->once())
            ->method('render')
            ->with(
                'categories/form',
                $this->callback(static function (array $data): bool {
                    return $data['error'] === 'Le nom de la catégorie est obligatoire.';
                })
            );

        $this->createController($app)->create();

        $this->assertSame(0, (int) $this->db->fetchField('SELECT COUNT(*) FROM categories'));
    }

    public function testCreateRejectsADuplicateCategoryName(): void
    {
        $this->db->runQuery('INSERT INTO categories (name) VALUES (?)', ['Boissons']);
        $app = $this->createApp('POST', [], [
            'name' => 'Boissons',
            'csrf_token' => str_repeat('a', 64),
        ]);
        $app->expects($this->once())
            ->method('render')
            ->with(
                'categories/form',
                $this->callback(static function (array $data): bool {
                    return strpos($data['error'], 'existe déjà') !== false;
                })
            );

        $this->createController($app)->create();

        $this->assertSame(1, (int) $this->db->fetchField('SELECT COUNT(*) FROM categories'));
    }

    public function testUpdateChangesTheCategoryName(): void
    {
        $this->db->runQuery('INSERT INTO categories (name) VALUES (?)', ['Boissons']);
        $app = $this->createApp('POST', [], [
            'name' => 'Produits de voyage',
            'csrf_token' => str_repeat('a', 64),
        ]);
        $app->expects($this->once())->method('redirect')->with('/categories');

        $this->createController($app)->update(1);

        $this->assertSame('Produits de voyage', $this->db->fetchField('SELECT name FROM categories'));
    }

    public function testDeleteMovesAnUnusedCategoryToTrash(): void
    {
        $this->db->runQuery('INSERT INTO categories (name) VALUES (?)', ['Boissons']);
        $app = $this->createApp('POST', [], ['csrf_token' => str_repeat('a', 64)]);
        $app->expects($this->once())->method('redirect')->with('/categories');

        $this->createController($app)->delete(1);

        $this->assertNotNull($this->db->fetchField('SELECT deleted_at FROM categories WHERE id = 1'));
        $this->assertSame(1, (int) $this->db->fetchField('SELECT COUNT(*) FROM categories'));
    }

    public function testDeleteRejectsACategoryThatHasProducts(): void
    {
        $this->db->runQuery('INSERT INTO categories (name) VALUES (?)', ['Boissons']);
        $this->db->runQuery(
            'INSERT INTO products (name, description, price, stock, category_id) VALUES (?, ?, ?, ?, ?)',
            ['Eau', 'Bouteille d’eau', 1000, 10, 1]
        );
        $app = $this->createApp('POST', [], ['csrf_token' => str_repeat('a', 64)]);
        $app->expects($this->once())
            ->method('render')
            ->with(
                'categories/index',
                $this->callback(static function (array $data): bool {
                    return strpos($data['error'], 'contient des produits') !== false;
                })
            );

        $this->createController($app)->delete(1);

        $this->assertSame(1, (int) $this->db->fetchField('SELECT COUNT(*) FROM categories'));
    }

    public function testCreateRejectsAnInvalidCsrfToken(): void
    {
        $app = $this->createApp('POST', [], [
            'name' => 'Boissons',
            'csrf_token' => 'invalid',
        ]);
        $app->expects($this->once())
            ->method('render')
            ->with(
                'categories/form',
                $this->callback(static function (array $data): bool {
                    return strpos($data['error'], 'session a expiré') !== false;
                })
            );

        $this->createController($app)->create();

        $this->assertSame(0, (int) $this->db->fetchField('SELECT COUNT(*) FROM categories'));
    }

    /**
     * @param array<string,string> $queryData
     * @param array<string,string> $postData
     * @return Engine&MockObject
     */
    private function createApp(string $method = 'GET', array $queryData = [], array $postData = []): Engine
    {
        $request = new Request([
            'url' => '/categories',
            'base' => '',
            'method' => $method,
            'referrer' => '',
            'ip' => '127.0.0.1',
            'ajax' => false,
            'scheme' => 'https',
            'user_agent' => '',
            'type' => 'application/x-www-form-urlencoded',
            'length' => 0,
            'query' => new Collection([]),
            'data' => new Collection($postData),
            'cookies' => new Collection([]),
            'files' => new Collection([]),
            'secure' => true,
            'accept' => 'text/html',
            'proxy_ip' => '',
            'host' => 'example.test',
            'servername' => 'example.test',
        ]);
        if ($queryData !== []) {
            $request->query->setData($queryData);
        }

        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'render', 'redirect', 'halt'])
            ->getMock();
        $app->method('request')->willReturn($request);

        return $app;
    }

    private function createController(Engine $app): CategoryController
    {
        return new CategoryController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        );
    }

    private function applyCatalogMigration(): void
    {
        $migrationPath = dirname(__DIR__, 2)
            . DIRECTORY_SEPARATOR . 'migrations'
            . DIRECTORY_SEPARATOR . '20261208141100_create_categories_products.sql';
        $sql = file_get_contents($migrationPath);
        if ($sql === false) {
            $this->fail('Unable to read the product catalog migration.');
        }

        $statements = preg_split('/;\s*[\r\n]+/u', $sql);
        if ($statements === false) {
            $this->fail('Unable to split the product catalog migration.');
        }

        foreach ($statements as $statement) {
            $statement = trim($statement);
            if ($statement !== '') {
                $this->db->exec($statement);
            }
        }

        $this->db->exec('ALTER TABLE categories ADD COLUMN deleted_at TEXT NULL');
    }
}
