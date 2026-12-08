<?php

declare(strict_types=1);

namespace Tests\Unit;

use flight\database\SimplePdo;
use PDOException;
use PHPUnit\Framework\TestCase;

class UserRoleMigrationTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->runQuery(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )'
        );
        $this->db->runQuery(
            'INSERT INTO users (email, password_hash, created_at, updated_at) VALUES (?, ?, ?, ?)',
            ['existing@example.test', 'hash', '2026-01-01 00:00:00', '2026-01-01 00:00:00']
        );
        $this->applyRoleMigration();
    }

    public function testExistingUsersReceiveTheSimpleUserRole(): void
    {
        $user = $this->db->runQuery(
            'SELECT role FROM users WHERE email = ?',
            ['existing@example.test']
        )->fetch(\PDO::FETCH_ASSOC);

        $this->assertIsArray($user);
        $this->assertSame('user', $user['role']);
    }

    public function testOnlyDeclaredRolesCanBeStored(): void
    {
        $this->db->runQuery(
            'INSERT INTO users (email, password_hash, created_at, updated_at, role) VALUES (?, ?, ?, ?, ?)',
            ['manager@example.test', 'hash', '2026-01-01 00:00:00', '2026-01-01 00:00:00', 'manager']
        );

        $this->expectException(PDOException::class);
        $this->db->runQuery(
            'INSERT INTO users (email, password_hash, created_at, updated_at, role) VALUES (?, ?, ?, ?, ?)',
            ['admin@example.test', 'hash', '2026-01-01 00:00:00', '2026-01-01 00:00:00', 'admin']
        );
    }

    private function applyRoleMigration(): void
    {
        $migrationPath = dirname(__DIR__, 2)
            . DIRECTORY_SEPARATOR . 'migrations'
            . DIRECTORY_SEPARATOR . '20261208141400_add_user_roles.sql';
        $sql = file_get_contents($migrationPath);
        if ($sql === false) {
            $this->fail('Unable to read the user roles migration.');
        }

        $this->db->exec($sql);
    }
}
