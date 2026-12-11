<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\ProfileController;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Request;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ProfileControllerTest extends TestCase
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
                first_name TEXT NOT NULL,
                last_name TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                phone TEXT NOT NULL DEFAULT \'\',
                role TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )'
        );
        $this->db->runQuery(
            'INSERT INTO users (id, first_name, last_name, email, phone, role, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [7, 'Client', 'Test', 'client@example.test', '', 'client', 'old']
        );
        $this->db->runQuery(
            'CREATE TABLE password_reset_tokens (email TEXT PRIMARY KEY)'
        );

        $this->sessionPath = sys_get_temp_dir() . '/flight-profile-test-' . bin2hex(random_bytes(8));
        $this->session = new Session([
            'test_mode' => true,
            'test_session_id' => bin2hex(random_bytes(16)),
            'save_path' => $this->sessionPath,
            'prefix' => 'test_',
            'auto_commit' => false,
        ]);
        $this->session->set('auth_user_id', 7);
        $this->session->set('auth_email', 'client@example.test');
        $this->session->set('csrf_token', str_repeat('a', 64));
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

    public function testProfileChangesAreSavedToTheSignedInAccount(): void
    {
        $app = $this->createApp([
            'csrf_token' => str_repeat('a', 64),
            'first_name' => 'Miora',
            'last_name' => 'Randria',
            'email' => 'miora@example.test',
            'phone' => '+261 34 00 000 00',
        ]);
        $app->expects($this->once())->method('redirect')->with('/profil');

        (new ProfileController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        ))->update();

        $profile = $this->db->runQuery(
            'SELECT first_name, last_name, email, phone FROM users WHERE id = ?',
            [7]
        )->fetch(\PDO::FETCH_ASSOC);
        $this->assertIsArray($profile);
        $this->assertSame('Miora', $profile['first_name']);
        $this->assertSame('Randria', $profile['last_name']);
        $this->assertSame('miora@example.test', $profile['email']);
        $this->assertSame('+261 34 00 000 00', $profile['phone']);
        $this->assertSame('miora@example.test', $this->session->get('auth_email'));
    }

    public function testAdminCanUpdateTheirOwnProfile(): void
    {
        $this->db->runQuery(
            'INSERT INTO users (id, first_name, last_name, email, phone, role, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [8, 'Admin', 'Test', 'admin@example.test', '', 'admin', 'old']
        );
        $this->session->set('auth_user_id', 8);
        $this->session->set('auth_email', 'admin@example.test');
        $this->session->set('auth_role', 'admin');

        $app = $this->createApp([
            'csrf_token' => str_repeat('a', 64),
            'first_name' => 'Admin',
            'last_name' => 'Randria',
            'email' => 'admin@example.test',
            'phone' => '+261 34 00 000 00',
        ]);
        $app->expects($this->once())->method('redirect')->with('/profil');

        (new ProfileController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        ))->update();

        $profile = $this->db->runQuery(
            'SELECT first_name, last_name, email, phone, role FROM users WHERE id = ?',
            [8]
        )->fetch(\PDO::FETCH_ASSOC);
        $this->assertIsArray($profile);
        $this->assertSame('Admin', $profile['first_name']);
        $this->assertSame('Randria', $profile['last_name']);
        $this->assertSame('+261 34 00 000 00', $profile['phone']);
        $this->assertSame('admin', $profile['role']);
    }

    /**
     * @param array<string,string> $postData
     * @return Engine&MockObject
     */
    private function createApp(array $postData): Engine
    {
        $request = new Request([
            'url' => '/profil',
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
            ->addMethods(['request', 'redirect', 'render', 'halt'])
            ->getMock();
        $app->method('request')->willReturn($request);

        return $app;
    }
}
