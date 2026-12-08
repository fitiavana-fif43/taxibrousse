<?php

declare(strict_types=1);

namespace Tests\Unit;

use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class UserRoleMigrationTest extends TestCase
{
    public function testFreshMigrationsCreateCanonicalRolesWithoutDuplicateColumn(): void
    {
        $db = $this->createDatabase();
        $db->exec(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email VARCHAR(254) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )'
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
            "INSERT INTO users (email, password_hash, created_at, updated_at)
             VALUES ('existing@example.test', 'existing-hash', 'created', 'updated')"
        );
        $db->exec(
            "INSERT INTO password_reset_tokens (email, token_hash, expires_at)
             VALUES ('existing@example.test', 'reset-hash', 'expires')"
        );

        $this->applyMigration($db, '20261208104400_add_user_roles_and_status.sql');
        $this->applyMigration($db, '20261208141000_add_user_names_and_customer_roles.sql');
        $this->applyMigration($db, '20261208141400_add_user_roles.sql');
        $this->applyMigration($db, '20261208141500_normalize_user_roles.sql');

        $user = $this->fetchOne(
            $db,
            'SELECT first_name, last_name, email, password_hash, role, is_active FROM users'
        );
        $this->assertIsArray($user);
        $this->assertSame('', $user['first_name']);
        $this->assertSame('', $user['last_name']);
        $this->assertSame('existing@example.test', $user['email']);
        $this->assertSame('existing-hash', $user['password_hash']);
        $this->assertSame('user', $user['role']);
        $this->assertSame(1, (int) $user['is_active']);
        $this->assertSame(
            [['email' => 'existing@example.test', 'token_hash' => 'reset-hash', 'expires_at' => 'expires']],
            $this->fetchAll($db, 'SELECT email, token_hash, expires_at FROM password_reset_tokens')
        );
        $this->assertSame([], $this->fetchAll($db, 'PRAGMA foreign_key_check'));

        $this->expectException(PDOException::class);
        $db->exec(
            "INSERT INTO users (email, password_hash, created_at, updated_at, role)
             VALUES ('invalid@example.test', 'hash', 'created', 'updated', 'admin')"
        );
    }

    public function testLegacyCustomerRolesAreConvertedAndResetTokensArePreserved(): void
    {
        $db = $this->createDatabase();
        $db->exec(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                first_name VARCHAR(255) NOT NULL DEFAULT \'\',
                last_name VARCHAR(255) NOT NULL DEFAULT \'\',
                email VARCHAR(254) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                role TEXT NOT NULL DEFAULT \'client\' CHECK (role IN (\'client\', \'admin\')),
                is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1))
            )'
        );
        $db->exec(
            'CREATE TABLE password_reset_tokens (
                email VARCHAR(254) PRIMARY KEY,
                token_hash CHAR(64) NOT NULL UNIQUE,
                expires_at TEXT NOT NULL,
                FOREIGN KEY (email) REFERENCES users (email) ON DELETE CASCADE
            )'
        );
        $insertUser = $db->prepare(
            'INSERT INTO users (first_name, last_name, email, password_hash, created_at, updated_at, role, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $insertUser->execute(['Miora', 'Rand', 'client@example.test', 'client-hash', 'created-1', 'updated-1', 'client', 1]);
        $insertUser->execute(['Manager', 'Account', 'manager@example.test', 'admin-hash', 'created-2', 'updated-2', 'admin', 0]);
        $db->exec(
            "INSERT INTO password_reset_tokens (email, token_hash, expires_at)
             VALUES ('manager@example.test', 'reset-hash', 'expires')"
        );

        $this->applyMigration($db, '20261208141500_normalize_user_roles.sql');

        $users = $this->fetchAll(
            $db,
            'SELECT first_name, last_name, email, password_hash, role, is_active FROM users ORDER BY id'
        );
        $this->assertCount(2, $users);
        $this->assertSame('Miora', $users[0]['first_name']);
        $this->assertSame('Rand', $users[0]['last_name']);
        $this->assertSame('client@example.test', $users[0]['email']);
        $this->assertSame('client-hash', $users[0]['password_hash']);
        $this->assertSame('user', $users[0]['role']);
        $this->assertSame('manager', $users[1]['role']);
        $this->assertSame(0, (int) $users[1]['is_active']);
        $this->assertSame(
            [['email' => 'manager@example.test', 'token_hash' => 'reset-hash', 'expires_at' => 'expires']],
            $this->fetchAll($db, 'SELECT email, token_hash, expires_at FROM password_reset_tokens')
        );
        $this->assertSame([], $this->fetchAll($db, 'PRAGMA foreign_key_check'));

        $db->exec("DELETE FROM users WHERE email = 'manager@example.test'");
        $this->assertSame(0, (int) $this->fetchColumn($db, 'SELECT COUNT(*) FROM password_reset_tokens'));
    }

    private function createDatabase(): PDO
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('PRAGMA foreign_keys = ON');

        return $db;
    }

    private function applyMigration(PDO $db, string $filename): void
    {
        $path = dirname(__DIR__, 2) . '/migrations/' . $filename;
        $sql = file_get_contents($path);
        $this->assertIsString($sql);
        $statements = preg_split('/;\s*[\r\n]+/u', $sql);
        $this->assertIsArray($statements);

        $db->beginTransaction();
        try {
            foreach ($statements as $statement) {
                if (trim($statement) !== '') {
                    $db->exec($statement);
                }
            }
            $db->commit();
        } catch (\Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * @return array<string,mixed>
     */
    private function fetchOne(PDO $db, string $sql): array
    {
        $statement = $db->query($sql);
        if ($statement === false) {
            throw new RuntimeException('Unable to execute migration test query.');
        }

        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new RuntimeException('Migration test query returned no row.');
        }

        return $row;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function fetchAll(PDO $db, string $sql): array
    {
        $statement = $db->query($sql);
        if ($statement === false) {
            throw new RuntimeException('Unable to execute migration test query.');
        }

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function fetchColumn(PDO $db, string $sql): mixed
    {
        $statement = $db->query($sql);
        if ($statement === false) {
            throw new RuntimeException('Unable to execute migration test query.');
        }

        return $statement->fetchColumn();
    }
}
