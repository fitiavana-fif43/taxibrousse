<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\Config;
use App\Utils\DatabaseFactory;
use flight\database\SimplePdo;
use PDOException;
use PHPUnit\Framework\TestCase;

class ProductSchemaTest extends TestCase
{
    /** @var string */
    private $dbPath;

    /** @var SimplePdo */
    private $db;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/taxibrousse_products_' . uniqid('', true) . '.sqlite';
        $config = new Config([
            'database' => [
                'driver' => 'sqlite',
                'file_path' => $this->dbPath,
            ],
        ]);

        $this->db = DatabaseFactory::create($config);
        $this->applyCatalogMigration();
    }

    protected function tearDown(): void
    {
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    public function testSqliteForeignKeysAreEnabled(): void
    {
        $this->assertSame(1, (int) $this->db->runQuery('PRAGMA foreign_keys')->fetchColumn());
    }

    public function testProductsCanShareACategoryButCannotReferenceAMissingCategory(): void
    {
        $this->db->runQuery('INSERT INTO categories (name) VALUES (?)', ['Boissons']);
        $this->db->runQuery(
            'INSERT INTO products (name, description, price, stock, category_id) VALUES (?, ?, ?, ?, ?)',
            ['Eau', 'Bouteille d’eau', 1000, 10, 1]
        );
        $this->db->runQuery(
            'INSERT INTO products (name, description, price, stock, category_id) VALUES (?, ?, ?, ?, ?)',
            ['Jus', 'Jus de fruit', 2000, 5, 1]
        );

        $this->assertSame(
            2,
            (int) $this->db->fetchField(
                'SELECT COUNT(*) FROM products WHERE category_id = ?',
                [1]
            )
        );

        $this->expectException(PDOException::class);
        $this->db->runQuery(
            'INSERT INTO products (name, description, price, stock, category_id) VALUES (?, ?, ?, ?, ?)',
            ['Snack', 'Produit test', 500, 3, 999]
        );
    }

    public function testNegativePriceIsRejected(): void
    {
        $this->db->runQuery('INSERT INTO categories (name) VALUES (?)', ['Boissons']);

        $this->expectException(PDOException::class);
        $this->db->runQuery(
            'INSERT INTO products (name, description, price, stock, category_id) VALUES (?, ?, ?, ?, ?)',
            ['Eau', 'Bouteille d’eau', -1, 10, 1]
        );
    }

    public function testNegativeStockIsRejected(): void
    {
        $this->db->runQuery('INSERT INTO categories (name) VALUES (?)', ['Boissons']);

        $this->expectException(PDOException::class);
        $this->db->runQuery(
            'INSERT INTO products (name, description, price, stock, category_id) VALUES (?, ?, ?, ?, ?)',
            ['Eau', 'Bouteille d’eau', 1000, -1, 1]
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
    }
}
