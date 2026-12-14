<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\AdminPasswordResetController;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Request;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class AdminPasswordResetControllerTest extends TestCase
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
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                role TEXT NOT NULL DEFAULT \'client\',
                is_active INTEGER NOT NULL DEFAULT 1
            )'
        );
        $this->db->runQuery(
            'CREATE TABLE password_reset_requests (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email TEXT NOT NULL UNIQUE,
                requested_at TEXT NOT NULL,
                code_hash TEXT,
                expires_at TEXT,
                attempts INTEGER NOT NULL DEFAULT 0,
                issued_by INTEGER,
                used_at TEXT
            )'
        );

        $this->sessionPath = sys_get_temp_dir() . '/flight-admin-reset-test-' . bin2hex(random_bytes(8));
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

    public function testAdminIssuesHashedSixDigitCodeForClientRequest(): void
    {
        $adminId = $this->createUser('admin@example.test', 'admin');
        $this->createUser('client@example.test', 'client');
        $requestId = $this->createRequest('client@example.test');
        $this->session->set('auth_user_id', $adminId);
        $this->session->set('csrf_token', str_repeat('a', 64));
        $app = $this->createApp([
            'csrf_token' => str_repeat('a', 64),
            'request_id' => (string) $requestId,
        ]);
        $app->expects($this->once())
            ->method('redirect')
            ->with('/admin/password-reset-requests');

        $issuedAt = time();
        $controller = new AdminPasswordResetController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        );
        $controller->generateCode();

        $request = $this->db->runQuery(
            'SELECT code_hash, expires_at, attempts, issued_by FROM password_reset_requests WHERE id = ?',
            [$requestId]
        )->fetch(\PDO::FETCH_ASSOC);
        $this->assertIsArray($request);
        $code = $this->session->get('admin_password_reset_code');
        $expiresAt = strtotime((string) $request['expires_at'] . ' UTC');

        $this->assertIsString($code);
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $code);
        $this->assertNotSame($code, $request['code_hash']);
        $this->assertTrue(password_verify($code, $request['code_hash']));
        $this->assertGreaterThanOrEqual($issuedAt + 899, $expiresAt);
        $this->assertLessThanOrEqual($issuedAt + 900, $expiresAt);
        $this->assertSame(0, (int) $request['attempts']);
        $this->assertSame($adminId, (int) $request['issued_by']);
        $this->assertSame('client@example.test', $this->session->get('admin_password_reset_email'));
    }

    public function testAdminDashboardListsOnlyPendingActiveClientRequests(): void
    {
        $this->createUser('admin@example.test', 'admin');
        $this->createUser('client@example.test', 'client');
        $this->createUser('disabled@example.test', 'client', 0);
        $this->createRequest('client@example.test');
        $this->createRequest('disabled@example.test');
        $this->session->set('csrf_token', str_repeat('b', 64));
        $app = $this->createApp([]);
        $app->expects($this->once())->method('render')->with(
            'admin/password-reset-requests/index',
            $this->callback(static function (array $data): bool {
                return count($data['requests']) === 1
                    && $data['requests'][0]['email'] === 'client@example.test'
                    && !array_key_exists('code_hash', $data['requests'][0]);
            })
        );

        $controller = new AdminPasswordResetController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        );
        $controller->index();
    }

    public function testInvalidCsrfDoesNotGenerateCode(): void
    {
        $adminId = $this->createUser('admin@example.test', 'admin');
        $this->createUser('client@example.test', 'client');
        $requestId = $this->createRequest('client@example.test');
        $this->session->set('auth_user_id', $adminId);
        $this->session->set('csrf_token', str_repeat('a', 64));
        $app = $this->createApp([
            'csrf_token' => 'invalid',
            'request_id' => (string) $requestId,
        ]);
        $app->expects($this->once())->method('redirect')->with('/admin/password-reset-requests');

        $controller = new AdminPasswordResetController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        );
        $controller->generateCode();

        $request = $this->db->runQuery(
            'SELECT code_hash FROM password_reset_requests WHERE id = ?',
            [$requestId]
        )->fetch(\PDO::FETCH_ASSOC);
        $this->assertNull($request['code_hash']);
        $this->assertNull($this->session->get('admin_password_reset_code'));
    }

    private function createUser(string $email, string $role, int $active = 1): int
    {
        $this->db->runQuery(
            'INSERT INTO users (email, password_hash, created_at, updated_at, role, is_active)
             VALUES (?, ?, ?, ?, ?, ?)',
            [$email, password_hash('secure test password', PASSWORD_DEFAULT), gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s'), $role, $active]
        );
        return (int) $this->db->lastInsertId();
    }

    private function createRequest(string $email): int
    {
        $this->db->runQuery(
            'INSERT INTO password_reset_requests (email, requested_at) VALUES (?, ?)',
            [$email, gmdate('Y-m-d H:i:s')]
        );
        return (int) $this->db->lastInsertId();
    }

    /**
     * @param array<string,string> $postData
     * @return Engine&MockObject
     */
    private function createApp(array $postData): Engine
    {
        $request = new Request([
            'url' => '/',
            'base' => '',
            'method' => 'POST',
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

        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'render', 'redirect'])
            ->getMock();
        $app->method('request')->willReturn($request);

        return $app;
    }
}
