<?php

declare(strict_types=1);

namespace Tests\Unit;

use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class UserRoleMigrationTest extends TestCase
{
    public function testMigrationPreservesUsersAndPasswordResetTokensWhileConvertingRoles(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('PRAGMA foreign_keys = ON');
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

        $insertUser = $db->prepare(
            'INSERT INTO users (email, password_hash, created_at, updated_at)
             VALUES (?, ?, ?, ?)'
        );
        $insertUser->execute(['client@example.test', 'hash-client', 'created-1', 'updated-1']);
        $clientId = (int) $db->lastInsertId();
        $insertUser->execute(['manager@example.test', 'hash-manager', 'created-2', 'updated-2']);
        $managerId = (int) $db->lastInsertId();
        $insertUser->execute(['admin@example.test', 'hash-admin', 'created-3', 'updated-3']);
        $adminId = (int) $db->lastInsertId();
        $db->exec(
            "INSERT INTO password_reset_tokens (email, token_hash, expires_at)
             VALUES ('manager@example.test', 'token-hash', 'expires')"
        );

        $legacyMigrationPath = dirname(__DIR__, 2)
            . '/migrations/20261208104400_add_user_roles_and_status.sql';
        $legacyMigration = file_get_contents($legacyMigrationPath);
        $this->assertIsString($legacyMigration);
        $db->exec($legacyMigration);
        $db->exec("UPDATE users SET role = 'manager', is_active = 0 WHERE id = " . $managerId);
        $db->exec("UPDATE users SET role = 'administrator' WHERE id = " . $adminId);

        $migrationPath = dirname(__DIR__, 2)
            . '/migrations/20261208141000_add_user_names_and_customer_roles.sql';
        $migration = file_get_contents($migrationPath);
        $this->assertIsString($migration);

        $db->beginTransaction();
        try {
            $statements = preg_split('/;\s*[\r\n]+/u', $migration);
            $this->assertIsArray($statements);
            foreach ($statements as $statement) {
                if (trim($statement) !== '') {
                    $db->exec($statement);
                }
            }
            $db->commit();
        } catch (\Throwable $exception) {
            $db->rollBack();
            throw $exception;
        }

        $users = $this->fetchAll(
            $db,
            'SELECT id, first_name, last_name, email, password_hash, created_at, updated_at, role, is_active
             FROM users ORDER BY id'
        );
        $this->assertCount(3, $users);
        $this->assertSame($clientId, (int) $users[0]['id']);
        $this->assertSame('client', $users[0]['role']);
        $this->assertSame('hash-client', $users[0]['password_hash']);
        $this->assertSame('', $users[0]['first_name']);
        $this->assertSame($managerId, (int) $users[1]['id']);
        $this->assertSame('client', $users[1]['role']);
        $this->assertSame(0, (int) $users[1]['is_active']);
        $this->assertSame($adminId, (int) $users[2]['id']);
        $this->assertSame('admin', $users[2]['role']);

        $tokens = $this->fetchAll($db, 'SELECT email, token_hash, expires_at FROM password_reset_tokens');
        $this->assertSame([[
            'email' => 'manager@example.test',
            'token_hash' => 'token-hash',
            'expires_at' => 'expires',
        ]], $tokens);
        $this->assertSame([], $this->fetchAll($db, 'PRAGMA foreign_key_check'));

        $deleteManager = $db->prepare('DELETE FROM users WHERE id = ?');
        $deleteManager->execute([$managerId]);
        $this->assertSame(0, (int) $this->fetchColumn($db, 'SELECT COUNT(*) FROM password_reset_tokens'));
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
