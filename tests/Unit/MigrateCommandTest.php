<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Command\MigrateCommand;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

/**
 * Tests migration file selection and apply logic against a temp SQLite file
 * without bootstrapping the full Runway CLI.
 */
class MigrateCommandTest extends TestCase
{
    /** @var string */
    private $dbPath;

    /** @var string */
    private $migrationsDir;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/flight_skeleton_migrate_' . uniqid('', true) . '.sqlite';
        $this->migrationsDir = sys_get_temp_dir() . '/flight_skeleton_migrations_' . uniqid('', true);
        mkdir($this->migrationsDir, 0775, true);

        file_put_contents(
            $this->migrationsDir . '/20240101000000_test_table.sql',
            "CREATE TABLE IF NOT EXISTS demo (id INTEGER PRIMARY KEY, name TEXT);\n"
            . "INSERT INTO demo (name) VALUES ('alpha');\n"
        );
        file_put_contents(
            $this->migrationsDir . '/20240101000000_test_table.mysql.sql',
            "CREATE TABLE IF NOT EXISTS demo (id INT PRIMARY KEY, name VARCHAR(255));\n"
        );
        file_put_contents(
            $this->migrationsDir . '/20240102000000_other.sql',
            "CREATE TABLE IF NOT EXISTS other (id INTEGER PRIMARY KEY);\n"
        );
    }

    protected function tearDown(): void
    {
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
        $files = glob($this->migrationsDir . '/*');
        if ($files) {
            foreach ($files as $f) {
                unlink($f);
            }
        }
        if (is_dir($this->migrationsDir)) {
            rmdir($this->migrationsDir);
        }
    }

    public function testListMigrationFilesFiltersByDriver(): void
    {
        $sqlite = MigrateCommand::listMigrationFiles($this->migrationsDir, 'sqlite');
        $sqliteNames = array_map('basename', $sqlite);
        $this->assertSame(
            ['20240101000000_test_table.sql', '20240102000000_other.sql'],
            $sqliteNames
        );

        $mysql = MigrateCommand::listMigrationFiles($this->migrationsDir, 'mysql');
        $mysqlNames = array_map('basename', $mysql);
        $this->assertSame(['20240101000000_test_table.mysql.sql'], $mysqlNames);

        $this->assertTrue(MigrateCommand::isMysqlMigrationName('foo.mysql.sql'));
        $this->assertFalse(MigrateCommand::isMysqlMigrationName('foo.sql'));
    }

    public function testApplyMigrationsToSqlite(): void
    {
        $config = new Config([
            'database' => [
                'driver' => 'sqlite',
                'file_path' => $this->dbPath,
            ],
        ]);

        $db = DatabaseFactory::create($config);
        $this->assertInstanceOf(SimplePdo::class, $db);

        $db->exec(
            'CREATE TABLE IF NOT EXISTS _migrations (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL UNIQUE,
                applied_at TEXT NOT NULL
            )'
        );

        $files = MigrateCommand::listMigrationFiles($this->migrationsDir, 'sqlite');
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $name = basename($file);
            $sql = file_get_contents($file);
            if ($sql === false) {
                $this->fail('Unable to read migration file: ' . $name);
            }
            $db->beginTransaction();
            try {
                foreach ($this->splitSql($sql) as $statement) {
                    $db->exec($statement);
                }
                $stmt = $db->prepare('INSERT INTO _migrations (name, applied_at) VALUES (?, ?)');
                $stmt->execute([$name, date('c')]);
                $db->commit();
            } catch (\Throwable $e) {
                $db->rollBack();
                throw $e;
            }
        }

        $count = $db->fetchField('SELECT COUNT(*) FROM demo');
        $this->assertSame(1, (int) $count);

        $applied = $db->fetchField('SELECT COUNT(*) FROM _migrations');
        $this->assertSame(2, (int) $applied);

        // Second run should not re-apply (simulate tracking check)
        $names = $db->fetchAll('SELECT name FROM _migrations');
        $this->assertCount(2, $names);
    }

    public function testUserPreferencesMigrationBackfillsExistingUsersWithDefaults(): void
    {
        $config = new Config([
            'database' => [
                'driver' => 'sqlite',
                'file_path' => $this->dbPath,
            ],
        ]);
        $db = DatabaseFactory::create($config);
        $db->exec(
            'CREATE TABLE _migrations (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL UNIQUE,
                applied_at TEXT NOT NULL
            )'
        );
        $db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY)');
        $db->exec('INSERT INTO users (id) VALUES (1), (2)');

        $migrationPath = dirname(__DIR__, 2) . '/migrations/20261214120000_create_user_preferences.sql';
        $sql = file_get_contents($migrationPath);
        $this->assertIsString($sql);

        $command = new MigrateCommand([]);
        $applyMigration = new \ReflectionMethod(MigrateCommand::class, 'applyMigration');
        $applyMigration->setAccessible(true);
        $applyMigration->invoke($command, $db, basename($migrationPath), $sql);

        $this->assertSame(
            [
                ['user_id' => 1, 'language' => 'fr', 'notifications_enabled' => 1],
                ['user_id' => 2, 'language' => 'fr', 'notifications_enabled' => 1],
            ],
            $db->runQuery(
                'SELECT user_id, language, notifications_enabled
                 FROM user_preferences ORDER BY user_id'
            )->fetchAll(\PDO::FETCH_ASSOC)
        );
    }

    public function testSqliteMigrationCanRebuildReferencedUsersWithoutLosingData(): void
    {
        $config = new Config([
            'database' => [
                'driver' => 'sqlite',
                'file_path' => $this->dbPath,
            ],
        ]);
        $db = DatabaseFactory::create($config);
        $db->exec(
            'CREATE TABLE _migrations (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL UNIQUE,
                applied_at TEXT NOT NULL
            )'
        );
        $db->exec(
            "CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                first_name VARCHAR(255) NOT NULL DEFAULT '',
                last_name VARCHAR(255) NOT NULL DEFAULT '',
                email VARCHAR(254) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                role TEXT NOT NULL DEFAULT 'user' CHECK (role IN ('user', 'manager')),
                is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
                phone VARCHAR(32) NOT NULL DEFAULT ''
            )"
        );
        $db->exec(
            'CREATE TABLE password_reset_tokens (
                email VARCHAR(254) PRIMARY KEY,
                token_hash CHAR(64) NOT NULL UNIQUE,
                expires_at TEXT NOT NULL,
                FOREIGN KEY (email) REFERENCES users (email) ON DELETE CASCADE
            )'
        );
        $db->exec(
            'CREATE TABLE trips (
                id INTEGER PRIMARY KEY,
                created_by INTEGER NOT NULL,
                FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE RESTRICT
            )'
        );
        $db->exec(
            "INSERT INTO users (id, first_name, last_name, email, password_hash, created_at, updated_at, role, phone)
             VALUES (1, 'Miora', 'Rand', 'miora@example.test', 'hash', 'created', 'updated', 'manager', '0340000000')"
        );
        $db->exec(
            "INSERT INTO password_reset_tokens (email, token_hash, expires_at)
             VALUES ('miora@example.test', 'token-hash', 'expires')"
        );
        $db->exec('INSERT INTO trips (id, created_by) VALUES (1, 1)');

        $migrationPath = dirname(__DIR__, 2)
            . '/migrations/20261211110000_allow_client_user_role.sql';
        $sql = file_get_contents($migrationPath);
        $this->assertIsString($sql);

        $command = new MigrateCommand([]);
        $applyMigration = new \ReflectionMethod(MigrateCommand::class, 'applyMigration');
        $applyMigration->setAccessible(true);
        $applyMigration->invoke($command, $db, basename($migrationPath), $sql);

        $user = $db->runQuery(
            'SELECT first_name, last_name, email, role, phone FROM users WHERE id = 1'
        )->fetch(\PDO::FETCH_ASSOC);
        $this->assertIsArray($user);
        $this->assertSame('Miora', $user['first_name']);
        $this->assertSame('Rand', $user['last_name']);
        $this->assertSame('miora@example.test', $user['email']);
        $this->assertSame('manager', $user['role']);
        $this->assertSame('0340000000', $user['phone']);
        $this->assertSame(
            [['email' => 'miora@example.test', 'token_hash' => 'token-hash', 'expires_at' => 'expires']],
            $db->runQuery(
                'SELECT email, token_hash, expires_at FROM password_reset_tokens'
            )->fetchAll(\PDO::FETCH_ASSOC)
        );
        $this->assertSame(1, (int) $db->fetchField('SELECT COUNT(*) FROM trips'));
        $this->assertSame([], $db->runQuery('PRAGMA foreign_key_check')->fetchAll(\PDO::FETCH_ASSOC));
        $this->assertSame(1, (int) $db->runQuery('PRAGMA foreign_keys')->fetchColumn());

        $db->runQuery(
            'INSERT INTO users (email, password_hash, created_at, updated_at, role)
             VALUES (?, ?, ?, ?, ?)',
            ['client@example.test', 'hash', 'created', 'updated', 'client']
        );
        $this->assertSame(2, (int) $db->fetchField('SELECT COUNT(*) FROM users'));
    }


    public function testSplitSqlPreservesUtf8Characters(): void
    {
        $sql = "-- comment with 日本語\n"
            . "INSERT INTO demo (name) VALUES ('Καλημέρα');\n"
            . "INSERT INTO demo (name) VALUES ('emoji 🚀');\n";

        $cmd = new MigrateCommand([]);
        $method = new \ReflectionMethod(MigrateCommand::class, 'splitSql');
        $method->setAccessible(true);
        /** @var array<int,string> $statements */
        $statements = $method->invoke($cmd, $sql);

        $this->assertCount(2, $statements);
        foreach ($statements as $statement) {
            $this->assertTrue(
                mb_check_encoding($statement, 'UTF-8'),
                'splitSql must keep statements as valid UTF-8'
            );
        }
        $this->assertStringContainsString('Καλημέρα', $statements[0]);
        $this->assertStringContainsString('🚀', $statements[1]);
    }

    /**
     * @return array<int,string>
     */
    private function splitSql(string $sql): array
    {
        $lines = preg_split('/\R/u', $sql);
        $cleaned = [];
        if ($lines !== false) {
            foreach ($lines as $line) {
                if (strpos(ltrim($line), '--') === 0) {
                    continue;
                }
                $cleaned[] = $line;
            }
        }
        $body = implode("\n", $cleaned);
        $parts = preg_split('/;\s*[\r\n]+/u', $body);
        $out = [];
        if ($parts !== false) {
            foreach ($parts as $part) {
                $part = trim($part);
                if ($part !== '') {
                    $out[] = $part;
                }
            }
        }
        return $out;
    }
}
