<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\AuthController;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Request;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class AuthControllerTest extends TestCase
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
                first_name TEXT NOT NULL DEFAULT \'\',
                last_name TEXT NOT NULL DEFAULT \'\',
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                role TEXT NOT NULL DEFAULT \'client\' CHECK (role IN (\'client\', \'admin\')),
                is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1))
            )'
        );
        $this->db->runQuery(
            'CREATE TABLE password_reset_tokens (email TEXT PRIMARY KEY, token_hash TEXT, expires_at TEXT)'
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

        $this->sessionPath = sys_get_temp_dir() . '/flight-auth-test-' . bin2hex(random_bytes(8));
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

    public function testRegistrationStoresOnlyHashedPasswordAndStartsSession(): void
    {
        $this->db->runQuery(
            'INSERT INTO users (email, password_hash, created_at, updated_at) VALUES (?, ?, ?, ?)',
            [
                'first@example.test',
                password_hash('another secure password', PASSWORD_DEFAULT),
                gmdate('Y-m-d H:i:s'),
                gmdate('Y-m-d H:i:s'),
            ]
        );
        $this->session->set('csrf_token', str_repeat('a', 64));
        $previousSessionId = $this->session->id();
        $app = $this->createApp([
            'first_name' => 'Example',
            'last_name' => 'Person',
            'email' => '  Example@Example.test ',
            'password' => 'a long secure password',
            'password_confirmation' => 'a long secure password',
            'csrf_token' => str_repeat('a', 64),
        ]);
        $app->expects($this->once())->method('redirect')->with('/');

        $controller = new AuthController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        );
        $controller->register();

        $user = $this->db->runQuery(
            'SELECT id, first_name, last_name, email, password_hash, role FROM users WHERE email = ?',
            ['example@example.test']
        )->fetch(\PDO::FETCH_ASSOC);

        $this->assertIsArray($user);
        $this->assertSame('Example', $user['first_name']);
        $this->assertSame('Person', $user['last_name']);
        $this->assertSame('client', $user['role']);
        $this->assertNotSame('a long secure password', $user['password_hash']);
        $this->assertTrue(password_verify('a long secure password', $user['password_hash']));
        $this->assertSame((int) $user['id'], $this->session->get('auth_user_id'));
        $this->assertSame('example@example.test', $this->session->get('auth_email'));
        $this->assertSame('client', $this->session->get('auth_role'));
        $this->assertNotSame($previousSessionId, $this->session->id());
    }

    public function testLoginStoresUserIdAndRegeneratesSession(): void
    {
        $passwordHash = password_hash('a long secure password', PASSWORD_DEFAULT);
        $this->db->runQuery(
            'INSERT INTO users (email, password_hash, created_at, updated_at) VALUES (?, ?, ?, ?)',
            [
                'first@example.test',
                password_hash('another secure password', PASSWORD_DEFAULT),
                gmdate('Y-m-d H:i:s'),
                gmdate('Y-m-d H:i:s'),
            ]
        );
        $this->db->runQuery(
            'INSERT INTO users (email, password_hash, created_at, updated_at, role) VALUES (?, ?, ?, ?, ?)',
            ['person@example.test', $passwordHash, gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s'), 'admin']
        );
        $userId = (int) $this->db->lastInsertId();
        $this->session->set('csrf_token', str_repeat('a', 64));
        $previousSessionId = $this->session->id();
        $app = $this->createApp([
            'email' => 'person@example.test',
            'password' => 'a long secure password',
            'csrf_token' => str_repeat('a', 64),
        ]);
        $app->expects($this->once())->method('redirect')->with('/');

        $controller = new AuthController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        );
        $controller->login();

        $this->assertSame($userId, $this->session->get('auth_user_id'));
        $this->assertSame('person@example.test', $this->session->get('auth_email'));
        $this->assertSame('admin', $this->session->get('auth_role'));
        $this->assertNotSame($previousSessionId, $this->session->id());
    }

    public function testInactiveUserCannotLogin(): void
    {
        $passwordHash = password_hash('a long secure password', PASSWORD_DEFAULT);
        $this->db->runQuery(
            'INSERT INTO users (email, password_hash, created_at, updated_at, is_active)
             VALUES (?, ?, ?, ?, 0)',
            ['disabled@example.test', $passwordHash, gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s')]
        );
        $this->session->set('csrf_token', str_repeat('a', 64));
        $app = $this->createApp([
            'email' => 'disabled@example.test',
            'password' => 'a long secure password',
            'csrf_token' => str_repeat('a', 64),
        ]);
        $app->expects($this->once())->method('render')->with(
            'login',
            $this->callback(static function (array $data): bool {
                return $data['mode'] === 'login'
                    && $data['error'] === 'Adresse e-mail ou mot de passe incorrect.';
            })
        );
        $app->expects($this->never())->method('redirect');

        $controller = new AuthController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        );
        $controller->login();

        $this->assertNull($this->session->get('auth_user_id'));
    }

    public function testLogoutClearsAuthenticationAndRegeneratesSession(): void
    {
        $this->session->set('auth_user_id', 17);
        $this->session->set('auth_email', 'person@example.test');
        $this->session->set('auth_role', 'client');
        $this->session->set('csrf_token', str_repeat('a', 64));
        $previousSessionId = $this->session->id();
        $app = $this->createApp([
            'csrf_token' => str_repeat('a', 64),
        ]);
        $app->expects($this->once())->method('redirect')->with('/');

        $controller = new AuthController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        );
        $controller->logout();

        $this->assertNull($this->session->get('auth_user_id'));
        $this->assertNull($this->session->get('auth_email'));
        $this->assertNull($this->session->get('auth_role'));
        $this->assertNotSame($previousSessionId, $this->session->id());
        $this->assertSame(64, strlen((string) $this->session->get('csrf_token')));
    }

    public function testResetCodePagePrefillsEmailFromValidatedQuery(): void
    {
        $app = $this->createApp([], ['email' => 'Person@Example.test']);
        $app->expects($this->once())->method('render')->with(
            'auth',
            $this->callback(static function (array $data): bool {
                return $data['mode'] === 'reset-code'
                    && $data['email'] === 'person@example.test';
            })
        );

        $controller = new AuthController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        );
        $controller->resetPasswordCodePage();
    }

    public function testClientResetRequestAppearsInAdminQueueWithoutSmtp(): void
    {
        $this->db->runQuery(
            'INSERT INTO users (email, password_hash, created_at, updated_at) VALUES (?, ?, ?, ?)',
            ['person@example.test', password_hash('old secure password', PASSWORD_DEFAULT), gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s')]
        );
        $this->session->set('csrf_token', str_repeat('a', 64));
        $app = $this->createApp([
            'email' => 'person@example.test',
            'csrf_token' => str_repeat('a', 64),
        ]);
        $app->expects($this->once())->method('render')->with(
            'auth',
            $this->callback(static function (array $data): bool {
                return $data['mode'] === 'forgot'
                    && $data['error'] === null
                    && strpos((string) $data['notice'], 'identique') !== false
                    && strpos((string) $data['notice'], 'administration') !== false;
            })
        );

        $controller = new AuthController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        );
        $controller->requestPasswordReset();

        $request = $this->db->runQuery(
            'SELECT email, code_hash, expires_at FROM password_reset_requests WHERE email = ?',
            ['person@example.test']
        )->fetch(\PDO::FETCH_ASSOC);
        $this->assertIsArray($request);
        $this->assertNull($request['code_hash']);
        $this->assertNull($request['expires_at']);
    }

    public function testUnknownEmailGetsSameGenericResetConfirmation(): void
    {
        $this->session->set('csrf_token', str_repeat('a', 64));
        $app = $this->createApp([
            'email' => 'person@example.test',
            'csrf_token' => str_repeat('a', 64),
        ]);
        $app->expects($this->once())->method('render')->with(
            'auth',
            $this->callback(static function (array $data): bool {
                return $data['mode'] === 'forgot'
                    && $data['error'] === null
                    && strpos((string) $data['notice'], 'identique') !== false;
            })
        );

        $controller = new AuthController($app, $this->db, $this->session, new Config(['app' => ['base_url' => '/']]));
        $controller->requestPasswordReset();

        $this->assertSame(
            0,
            (int) $this->db->runQuery('SELECT COUNT(*) FROM password_reset_requests')->fetchColumn()
        );
    }

    public function testAdminEmailResetKeepsGenericConfirmationWhenSmtpIsMissing(): void
    {
        $this->db->runQuery(
            'INSERT INTO users (email, password_hash, created_at, updated_at, role) VALUES (?, ?, ?, ?, ?)',
            ['admin@example.test', password_hash('old secure password', PASSWORD_DEFAULT), gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s'), 'admin']
        );
        $this->session->set('csrf_token', str_repeat('a', 64));
        $app = $this->createApp([
            'email' => 'admin@example.test',
            'csrf_token' => str_repeat('a', 64),
        ]);
        $app->expects($this->once())->method('render')->with(
            'auth',
            $this->callback(static function (array $data): bool {
                return $data['mode'] === 'forgot'
                    && $data['error'] === null
                    && strpos((string) $data['notice'], 'identique') !== false;
            })
        );

        $controller = new AuthController($app, $this->db, $this->session, new Config(['app' => ['base_url' => '/']]));
        $controller->requestPasswordReset();

        $this->assertSame(
            0,
            (int) $this->db->runQuery('SELECT COUNT(*) FROM password_reset_tokens')->fetchColumn()
        );
    }

    public function testRegistrationRejectsMissingCsrfToken(): void
    {
        $this->session->set('csrf_token', str_repeat('a', 64));
        $app = $this->createApp([
            'email' => 'person@example.test',
            'password' => 'a long secure password',
            'password_confirmation' => 'a long secure password',
            'csrf_token' => 'invalid',
        ]);
        $app->expects($this->once())->method('render')->with(
            'register',
            $this->callback(static function (array $data): bool {
                return $data['mode'] === 'register'
                    && $data['error'] === 'Votre session a expiré. Veuillez réessayer.';
            })
        );
        $app->expects($this->never())->method('redirect');

        $controller = new AuthController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        );
        $controller->register();

        $count = $this->db->runQuery('SELECT COUNT(*) FROM users')->fetchColumn();
        $this->assertSame(0, (int) $count);
    }

    public function testRegistrationRejectsMissingNames(): void
    {
        $this->session->set('csrf_token', str_repeat('a', 64));
        $app = $this->createApp([
            'email' => 'person@example.test',
            'password' => 'a long secure password',
            'password_confirmation' => 'a long secure password',
            'csrf_token' => str_repeat('a', 64),
        ]);
        $app->expects($this->once())->method('render')->with(
            'register',
            $this->callback(static function (array $data): bool {
                return $data['mode'] === 'register'
                    && strpos($data['error'], 'prénom et le nom') !== false;
            })
        );
        $app->expects($this->never())->method('redirect');

        $controller = new AuthController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        );
        $controller->register();

        $this->assertSame(0, (int) $this->db->runQuery('SELECT COUNT(*) FROM users')->fetchColumn());
    }

    public function testPasswordResetConsumesTokenAndReplacesPasswordHash(): void
    {
        $token = str_repeat('b', 64);
        $oldHash = password_hash('old secure password', PASSWORD_DEFAULT);
        $this->db->runQuery(
            'INSERT INTO users (email, password_hash, created_at, updated_at, role) VALUES (?, ?, ?, ?, ?)',
            ['person@example.test', $oldHash, gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s'), 'admin']
        );
        $this->db->runQuery(
            'INSERT INTO password_reset_tokens (email, token_hash, expires_at) VALUES (?, ?, ?)',
            ['person@example.test', hash('sha256', $token), gmdate('Y-m-d H:i:s', time() + 3600)]
        );
        $this->session->set('csrf_token', str_repeat('a', 64));
        $this->session->set('auth_email', 'person@example.test');
        $app = $this->createApp([
            'csrf_token' => str_repeat('a', 64),
            'token' => $token,
            'password' => 'new secure password',
            'password_confirmation' => 'new secure password',
        ]);
        $app->expects($this->once())->method('redirect')->with('/');

        $controller = new AuthController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        );
        $controller->resetPassword();

        $user = $this->db->runQuery(
            'SELECT password_hash FROM users WHERE email = ?',
            ['person@example.test']
        )->fetch(\PDO::FETCH_ASSOC);
        $resetCount = $this->db->runQuery('SELECT COUNT(*) FROM password_reset_tokens')->fetchColumn();

        $this->assertIsArray($user);
        $this->assertNotSame($oldHash, $user['password_hash']);
        $this->assertTrue(password_verify('new secure password', $user['password_hash']));
        $this->assertSame(0, (int) $resetCount);
        $this->assertNull($this->session->get('auth_email'));
    }

    public function testPasswordResetRejectsExpiredToken(): void
    {
        $token = str_repeat('c', 64);
        $oldHash = password_hash('old secure password', PASSWORD_DEFAULT);
        $this->db->runQuery(
            'INSERT INTO users (email, password_hash, created_at, updated_at, role) VALUES (?, ?, ?, ?, ?)',
            ['person@example.test', $oldHash, gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s'), 'admin']
        );
        $this->db->runQuery(
            'INSERT INTO password_reset_tokens (email, token_hash, expires_at) VALUES (?, ?, ?)',
            ['person@example.test', hash('sha256', $token), gmdate('Y-m-d H:i:s', time() - 60)]
        );
        $this->session->set('csrf_token', str_repeat('a', 64));
        $app = $this->createApp([
            'csrf_token' => str_repeat('a', 64),
            'token' => $token,
            'password' => 'new secure password',
            'password_confirmation' => 'new secure password',
        ]);
        $app->expects($this->once())->method('render')->with(
            'auth',
            $this->callback(static function (array $data): bool {
                return $data['mode'] === 'reset'
                    && strpos($data['error'], 'a expiré') !== false
                    && $data['token'] === '';
            })
        );
        $app->expects($this->never())->method('redirect');

        $controller = new AuthController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        );
        $controller->resetPassword();

        $user = $this->db->runQuery(
            'SELECT password_hash FROM users WHERE email = ?',
            ['person@example.test']
        )->fetch(\PDO::FETCH_ASSOC);
        $this->assertIsArray($user);
        $this->assertSame($oldHash, $user['password_hash']);
    }

    public function testEmailResetTokenCannotBypassClientAdminApproval(): void
    {
        $token = str_repeat('d', 64);
        $oldHash = password_hash('old secure password', PASSWORD_DEFAULT);
        $this->db->runQuery(
            'INSERT INTO users (email, password_hash, created_at, updated_at) VALUES (?, ?, ?, ?)',
            ['person@example.test', $oldHash, gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s')]
        );
        $this->db->runQuery(
            'INSERT INTO password_reset_tokens (email, token_hash, expires_at) VALUES (?, ?, ?)',
            ['person@example.test', hash('sha256', $token), gmdate('Y-m-d H:i:s', time() + 3600)]
        );
        $this->session->set('csrf_token', str_repeat('a', 64));
        $app = $this->createApp([
            'csrf_token' => str_repeat('a', 64),
            'token' => $token,
            'password' => 'new secure password',
            'password_confirmation' => 'new secure password',
        ]);
        $app->expects($this->once())->method('render')->with(
            'auth',
            $this->callback(static function (array $data): bool {
                return $data['mode'] === 'reset'
                    && strpos($data['error'], 'invalide') !== false
                    && $data['token'] === '';
            })
        );

        $controller = new AuthController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        );
        $controller->resetPassword();

        $user = $this->db->runQuery(
            'SELECT password_hash FROM users WHERE email = ?',
            ['person@example.test']
        )->fetch(\PDO::FETCH_ASSOC);
        $this->assertSame($oldHash, $user['password_hash']);
    }

    public function testClientResetCodeChangesPasswordAndCanOnlyBeUsedOnce(): void
    {
        $oldHash = password_hash('old secure password', PASSWORD_DEFAULT);
        $this->db->runQuery(
            'INSERT INTO users (email, password_hash, created_at, updated_at) VALUES (?, ?, ?, ?)',
            ['person@example.test', $oldHash, gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s')]
        );
        $codeHash = password_hash('123456', PASSWORD_DEFAULT);
        $this->db->runQuery(
            'INSERT INTO password_reset_requests (email, requested_at, code_hash, expires_at)
             VALUES (?, ?, ?, ?)',
            ['person@example.test', gmdate('Y-m-d H:i:s'), $codeHash, gmdate('Y-m-d H:i:s', time() + 900)]
        );
        $this->session->set('csrf_token', str_repeat('a', 64));
        $app = $this->createApp([
            'csrf_token' => str_repeat('a', 64),
            'email' => 'person@example.test',
            'code' => '123456',
            'password' => 'new secure password',
            'password_confirmation' => 'new secure password',
        ]);
        $app->expects($this->once())->method('redirect')->with('/');

        $controller = new AuthController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/', 'env' => 'test'], 'database' => ['driver' => 'sqlite']])
        );
        $controller->resetPasswordWithCode();

        $user = $this->db->runQuery(
            'SELECT password_hash FROM users WHERE email = ?',
            ['person@example.test']
        )->fetch(\PDO::FETCH_ASSOC);
        $request = $this->db->runQuery(
            'SELECT code_hash, used_at FROM password_reset_requests WHERE email = ?',
            ['person@example.test']
        )->fetch(\PDO::FETCH_ASSOC);

        $this->assertIsArray($user);
        $this->assertNotSame($oldHash, $user['password_hash']);
        $this->assertTrue(password_verify('new secure password', $user['password_hash']));
        $this->assertIsArray($request);
        $this->assertNull($request['code_hash']);
        $this->assertNotNull($request['used_at']);
        $this->assertNull($this->session->get('auth_email'));
    }

    public function testClientResetCodeCountsWrongCodesAndStopsAfterFiveAttempts(): void
    {
        $oldHash = password_hash('old secure password', PASSWORD_DEFAULT);
        $this->db->runQuery(
            'INSERT INTO users (email, password_hash, created_at, updated_at) VALUES (?, ?, ?, ?)',
            ['person@example.test', $oldHash, gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s')]
        );
        $this->db->runQuery(
            'INSERT INTO password_reset_requests (email, requested_at, code_hash, expires_at, attempts)
             VALUES (?, ?, ?, ?, 4)',
            [
                'person@example.test',
                gmdate('Y-m-d H:i:s'),
                password_hash('123456', PASSWORD_DEFAULT),
                gmdate('Y-m-d H:i:s', time() + 900),
            ]
        );
        $this->session->set('csrf_token', str_repeat('a', 64));
        $app = $this->createApp([
            'csrf_token' => str_repeat('a', 64),
            'email' => 'person@example.test',
            'code' => '000000',
            'password' => 'new secure password',
            'password_confirmation' => 'new secure password',
        ]);
        $app->expects($this->exactly(2))->method('render')->with(
            'auth',
            $this->callback(static function (array $data): bool {
                return $data['mode'] === 'reset-code'
                    && strpos($data['error'], 'limite d’essais') !== false;
            })
        );
        $app->expects($this->never())->method('redirect');

        $controller = new AuthController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/', 'env' => 'test'], 'database' => ['driver' => 'sqlite']])
        );
        $controller->resetPasswordWithCode();
        $controller->resetPasswordWithCode();

        $request = $this->db->runQuery(
            'SELECT attempts FROM password_reset_requests WHERE email = ?',
            ['person@example.test']
        )->fetch(\PDO::FETCH_ASSOC);
        $user = $this->db->runQuery(
            'SELECT password_hash FROM users WHERE email = ?',
            ['person@example.test']
        )->fetch(\PDO::FETCH_ASSOC);
        $this->assertSame(5, (int) $request['attempts']);
        $this->assertSame($oldHash, $user['password_hash']);
    }

    public function testClientResetCodeRejectsExpiredCode(): void
    {
        $oldHash = password_hash('old secure password', PASSWORD_DEFAULT);
        $this->db->runQuery(
            'INSERT INTO users (email, password_hash, created_at, updated_at) VALUES (?, ?, ?, ?)',
            ['person@example.test', $oldHash, gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s')]
        );
        $this->db->runQuery(
            'INSERT INTO password_reset_requests (email, requested_at, code_hash, expires_at)
             VALUES (?, ?, ?, ?)',
            [
                'person@example.test',
                gmdate('Y-m-d H:i:s'),
                password_hash('123456', PASSWORD_DEFAULT),
                gmdate('Y-m-d H:i:s', time() - 60),
            ]
        );
        $this->session->set('csrf_token', str_repeat('a', 64));
        $app = $this->createApp([
            'csrf_token' => str_repeat('a', 64),
            'email' => 'person@example.test',
            'code' => '123456',
            'password' => 'new secure password',
            'password_confirmation' => 'new secure password',
        ]);
        $app->expects($this->once())->method('render')->with(
            'auth',
            $this->callback(static function (array $data): bool {
                return $data['mode'] === 'reset-code'
                    && strpos($data['error'], 'expiré') !== false;
            })
        );

        $controller = new AuthController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/', 'env' => 'test'], 'database' => ['driver' => 'sqlite']])
        );
        $controller->resetPasswordWithCode();

        $user = $this->db->runQuery(
            'SELECT password_hash FROM users WHERE email = ?',
            ['person@example.test']
        )->fetch(\PDO::FETCH_ASSOC);
        $this->assertSame($oldHash, $user['password_hash']);
    }

    /**
     * @param array<string,string> $postData
     * @param array<string,string> $queryData
     * @return Engine&MockObject
     */
    private function createApp(array $postData, array $queryData = []): Engine
    {
        $request = new Request([
            'url' => $queryData === [] ? '/' : '/?' . http_build_query($queryData),
            'base' => '',
            'method' => 'POST',
            'referrer' => '',
            'ip' => '127.0.0.1',
            'ajax' => false,
            'scheme' => 'https',
            'user_agent' => '',
            'type' => 'application/x-www-form-urlencoded',
            'length' => 0,
            'query' => new Collection($queryData),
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
