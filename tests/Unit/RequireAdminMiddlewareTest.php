<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Middleware\RequireAdminMiddleware;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class RequireAdminMiddlewareTest extends TestCase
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
        $this->db->runQuery(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY,
                role TEXT NOT NULL,
                is_active INTEGER NOT NULL DEFAULT 1,
                deleted_at TEXT
            )'
        );
        $this->db->runQuery(
            'INSERT INTO users (id, role, is_active) VALUES (1, ?, 1), (2, ?, 1)',
            ['client', 'admin']
        );

        $this->sessionPath = sys_get_temp_dir() . '/flight-admin-middleware-test-' . bin2hex(random_bytes(8));
        $this->session = new Session([
            'test_mode' => true,
            'test_session_id' => bin2hex(random_bytes(16)),
            'save_path' => $this->sessionPath,
            'prefix' => 'test_',
            'auto_commit' => false,
        ]);
    }

    protected function tearDown(): void
    {
        $this->session->clear();
        $this->session->commit();
        foreach (glob($this->sessionPath . '/test_*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->sessionPath);
    }

    public function testRedirectsUnauthenticatedRequest(): void
    {
        $app = $this->createApp();
        $app->expects($this->once())->method('redirect')->with('/login');
        $app->expects($this->never())->method('halt');

        $this->assertFalse($this->createMiddleware($app)->before([]));
    }

    public function testRejectsClientEvenWhenSessionClaimsAdmin(): void
    {
        $this->session->set('auth_user_id', 1);
        $this->session->set('auth_role', 'admin');
        $app = $this->createApp();
        $app->expects($this->once())->method('halt')->with(403, 'Accès réservé à l’administration.');

        $this->assertFalse($this->createMiddleware($app)->before([]));
    }

    public function testAllowsAdminBasedOnCurrentDatabaseRole(): void
    {
        $this->session->set('auth_user_id', 2);
        $this->session->set('auth_role', 'client');
        $app = $this->createApp();
        $app->expects($this->never())->method('redirect');
        $app->expects($this->never())->method('halt');

        $this->assertTrue($this->createMiddleware($app)->before([]));
    }

    public function testRejectsDisabledAdminAccount(): void
    {
        $this->db->runQuery('UPDATE users SET is_active = 0 WHERE id = 2');
        $this->session->set('auth_user_id', 2);
        $app = $this->createApp();
        $app->expects($this->once())->method('halt')->with(403, 'Accès réservé à l’administration.');

        $this->assertFalse($this->createMiddleware($app)->before([]));
    }

    private function createMiddleware(Engine $app): RequireAdminMiddleware
    {
        return new RequireAdminMiddleware(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        );
    }

    /**
     * @return Engine&MockObject
     */
    private function createApp(): Engine
    {
        return $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['redirect', 'halt'])
            ->getMock();
    }
}
