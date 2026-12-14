<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Middleware\AuthenticatedUserMiddleware;
use App\Middleware\ClientMiddleware;
use App\Middleware\ManagerMiddleware;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Request;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CategoryAuthorizationMiddlewareTest extends TestCase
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
            "CREATE TABLE users (
                id INTEGER PRIMARY KEY,
                email TEXT NOT NULL UNIQUE,
                role TEXT NOT NULL CHECK (role IN ('client', 'user', 'manager', 'admin')),
                is_active INTEGER NOT NULL DEFAULT 1,
                deleted_at TEXT
            )"
        );
        $this->db->runQuery(
            'INSERT INTO users (id, email, role, is_active) VALUES (?, ?, ?, 1)',
            [1, 'user@example.test', 'user']
        );
        $this->db->runQuery(
            'INSERT INTO users (id, email, role, is_active) VALUES (?, ?, ?, 1)',
            [2, 'manager@example.test', 'manager']
        );
        $this->db->runQuery(
            'INSERT INTO users (id, email, role, is_active) VALUES (?, ?, ?, 1)',
            [3, 'client@example.test', 'client']
        );
        $this->db->runQuery(
            'INSERT INTO users (id, email, role, is_active) VALUES (?, ?, ?, 1)',
            [4, 'admin@example.test', 'admin']
        );

        $this->sessionPath = sys_get_temp_dir() . '/flight-role-test-' . bin2hex(random_bytes(8));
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
        if (is_dir($this->sessionPath)) {
            rmdir($this->sessionPath);
        }
    }

    public function testAuthenticatedUserMayAccessReadRoutes(): void
    {
        $this->session->set('auth_email', 'user@example.test');
        $app = $this->createApp('GET');
        $app->expects($this->never())->method('redirect');

        $this->createAuthenticatedMiddleware($app)->before([]);

        $this->assertSame('user', $this->session->get('auth_role'));
    }

    public function testClientMayAccessAuthenticatedClientRoutes(): void
    {
        $this->session->set('auth_email', 'client@example.test');
        $app = $this->createApp('GET');
        $app->expects($this->never())->method('redirect');

        $this->createAuthenticatedMiddleware($app)->before([]);

        $this->assertSame('client', $this->session->get('auth_role'));
    }

    public function testAdminMayAccessAuthenticatedRoutes(): void
    {
        $this->session->set('auth_email', 'admin@example.test');
        $app = $this->createApp('GET');
        $app->expects($this->never())->method('redirect');

        $this->createAuthenticatedMiddleware($app)->before([]);

        $this->assertSame('admin', $this->session->get('auth_role'));
    }

    public function testEmployeeCannotAccessClientOnlyRoutes(): void
    {
        $this->session->set('auth_email', 'user@example.test');
        $app = $this->createApp('GET');
        $app->expects($this->once())
            ->method('halt')
            ->with(403, 'Cette page est réservée aux clients.');

        $this->createClientMiddleware($app)->before([]);
    }

    public function testUnauthenticatedUserIsRedirectedToLogin(): void
    {
        $app = $this->createApp('GET');
        $app->expects($this->once())->method('redirect')->with('/login');

        $this->createAuthenticatedMiddleware($app)->before([]);
    }

    public function testDeletedUserSessionIsClearedAndRedirectedToLogin(): void
    {
        $this->session->set('auth_email', 'deleted@example.test');
        $this->session->set('csrf_token', str_repeat('a', 64));
        $app = $this->createApp('GET');
        $app->expects($this->once())->method('redirect')->with('/login');

        $this->createAuthenticatedMiddleware($app)->before([]);

        $this->assertNull($this->session->get('auth_email'));
        $this->assertIsString($this->session->get('csrf_token'));
    }

    public function testDisabledUserSessionIsClearedAndRedirectedToLogin(): void
    {
        $this->db->runQuery('UPDATE users SET is_active = 0 WHERE id = 1');
        $this->session->set('auth_email', 'user@example.test');
        $this->session->set('csrf_token', str_repeat('a', 64));
        $app = $this->createApp('GET');
        $app->expects($this->once())->method('redirect')->with('/login');

        $this->createAuthenticatedMiddleware($app)->before([]);

        $this->assertNull($this->session->get('auth_email'));
        $this->assertIsString($this->session->get('csrf_token'));
        $this->assertNotSame(str_repeat('a', 64), $this->session->get('csrf_token'));
    }

    public function testManagerMayAccessMutationRoutes(): void
    {
        $this->session->set('auth_email', 'manager@example.test');
        $app = $this->createApp('POST');
        $app->expects($this->never())->method('halt');

        $this->createManagerMiddleware($app)->before([]);

        $this->assertSame('manager', $this->session->get('auth_role'));
    }

    public function testSimpleUserIsForbiddenFromMutationRoutes(): void
    {
        $this->session->set('auth_email', 'user@example.test');
        $app = $this->createApp('POST');
        $app->expects($this->once())
            ->method('halt')
            ->with(403, 'Cette action est réservée au gestionnaire.');

        $this->createManagerMiddleware($app)->before([]);
    }

    /**
     * @return Engine&MockObject
     */
    private function createApp(string $method): Engine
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
            'data' => new Collection([]),
            'cookies' => new Collection([]),
            'files' => new Collection([]),
            'secure' => true,
            'accept' => 'text/html',
            'proxy_ip' => '',
            'host' => 'example.test',
            'servername' => 'example.test',
        ]);

        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'redirect', 'halt'])
            ->getMock();
        $app->method('request')->willReturn($request);

        return $app;
    }

    private function createAuthenticatedMiddleware(Engine $app): AuthenticatedUserMiddleware
    {
        return new AuthenticatedUserMiddleware(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        );
    }

    private function createManagerMiddleware(Engine $app): ManagerMiddleware
    {
        return new ManagerMiddleware(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        );
    }

    private function createClientMiddleware(Engine $app): ClientMiddleware
    {
        return new ClientMiddleware(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        );
    }
}
