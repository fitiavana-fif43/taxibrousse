<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\CustomerController;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Request;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CustomerControllerTest extends TestCase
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
        $this->db->exec('PRAGMA foreign_keys = ON');
        $this->db->runQuery(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                first_name TEXT NOT NULL DEFAULT \'\',
                last_name TEXT NOT NULL DEFAULT \'\',
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                role TEXT NOT NULL DEFAULT \'client\' CHECK (role IN (\'client\', \'user\', \'manager\', \'admin\')),
                is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
                deleted_at TEXT
            )'
        );
        $this->db->runQuery(
            'CREATE TABLE password_reset_tokens (
                email TEXT PRIMARY KEY,
                token_hash TEXT NOT NULL UNIQUE,
                expires_at TEXT NOT NULL,
                FOREIGN KEY (email) REFERENCES users (email) ON DELETE CASCADE
            )'
        );

        $this->sessionPath = sys_get_temp_dir() . '/flight-customer-test-' . bin2hex(random_bytes(8));
        $this->session = new Session([
            'test_mode' => true,
            'test_session_id' => bin2hex(random_bytes(16)),
            'save_path' => $this->sessionPath,
            'prefix' => 'test_',
            'auto_commit' => false,
        ]);
        $this->session->set('auth_user_id', 7);
        $this->session->set('csrf_token', str_repeat('a', 64));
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

    public function testIndexSearchesClientNamesAndEmailWithoutIncludingAdminsOrHashes(): void
    {
        $this->insertUser('Miora', 'Rand', 'miora@sample.test');
        $this->insertUser('Jean', 'Razafy', 'jean@sample.test');
        $this->insertUser('Lala', 'Martin', 'filter-only@sample.test');
        $this->insertUser('Tiana', 'User', 'legacy-user@sample.test', 'user');
        $this->insertUser('Admin', 'Account', 'admin@sample.test', 'admin');

        foreach ([
            ['Miora', 'miora@sample.test'],
            ['Razafy', 'jean@sample.test'],
            ['filter-only', 'filter-only@sample.test'],
            ['legacy-user', 'legacy-user@sample.test'],
        ] as $case) {
            $app = $this->createApp(['q' => $case[0]]);
            $app->expects($this->once())
                ->method('render')
                ->with(
                    'customers/index',
                    $this->callback(static function (array $data) use ($case): bool {
                        return $data['search'] === $case[0]
                            && count($data['customers']) === 1
                            && $data['customers'][0]['email'] === $case[1]
                            && !array_key_exists('password_hash', $data['customers'][0])
                            && $data['csrf_token'] === str_repeat('a', 64);
                    })
                );
            $app->expects($this->never())->method('halt');

            $controller = $this->createController($app);
            $controller->index();
        }
    }

    public function testShowRendersClientDetailsWithoutPasswordHash(): void
    {
        $this->insertUser('Miora', 'Rand', 'miora@sample.test');
        $app = $this->createApp([]);
        $app->expects($this->once())
            ->method('render')
            ->with(
                'customers/show',
                $this->callback(static function (array $data): bool {
                    return $data['customer']['first_name'] === 'Miora'
                        && $data['customer']['last_name'] === 'Rand'
                        && $data['customer']['email'] === 'miora@sample.test'
                        && $data['customer']['role'] === 'client'
                        && !array_key_exists('password_hash', $data['customer']);
                })
            );
        $app->expects($this->never())->method('halt');

        $this->createController($app)->show('1');
    }

    public function testShowRendersLegacyUserAccountAsCustomerWithoutPasswordHash(): void
    {
        $this->insertUser('Tiana', 'User', 'legacy-user@sample.test', 'user');
        $app = $this->createApp([]);
        $app->expects($this->once())
            ->method('render')
            ->with(
                'customers/show',
                $this->callback(static function (array $data): bool {
                    return $data['customer']['email'] === 'legacy-user@sample.test'
                        && $data['customer']['role'] === 'user'
                        && !array_key_exists('password_hash', $data['customer']);
                })
            );
        $app->expects($this->never())->method('halt');

        $this->createController($app)->show('1');
    }

    public function testAdminAccountIsNotAvailableAsCustomerDetail(): void
    {
        $this->insertUser('Admin', 'Account', 'admin@sample.test', 'admin');
        $app = $this->createApp([]);
        $app->expects($this->once())->method('halt')->with(404, 'Client introuvable.');
        $app->expects($this->never())->method('render');

        $this->createController($app)->show('1');
    }

    public function testShowReturnsNotFoundForInvalidOrMissingCustomer(): void
    {
        $app = $this->createApp([]);
        $app->expects($this->once())->method('halt')->with(404, 'Client introuvable.');
        $app->expects($this->never())->method('render');

        $this->createController($app)->show('not-an-id');
    }

    public function testEditFormPrefillsClientFields(): void
    {
        $this->insertUser('Miora', 'Rand', 'miora@sample.test');
        $app = $this->createApp([]);
        $app->expects($this->once())
            ->method('render')
            ->with(
                'customers/form',
                $this->callback(static function (array $data): bool {
                    return (int) $data['customer']['id'] === 1
                        && $data['customer']['email'] === 'miora@sample.test';
                })
            );

        $this->createController($app)->editForm('1');
    }

    public function testUpdateChangesClientFieldsButDoesNotChangeRoleOrPassword(): void
    {
        $passwordHash = password_hash('secure existing password', PASSWORD_DEFAULT);
        $this->insertUser('Miora', 'Rand', 'miora@sample.test', 'client', $passwordHash);
        $app = $this->createApp([], [
            'csrf_token' => str_repeat('a', 64),
            'first_name' => ' Miora ',
            'last_name' => ' Ranaivo ',
            'email' => ' MIORA.NEW@SAMPLE.TEST ',
        ], 'POST');
        $app->expects($this->once())->method('redirect')->with('/customers/1');

        $this->createController($app)->update('1');

        $user = $this->db->runQuery(
            'SELECT first_name, last_name, email, password_hash, role FROM users WHERE id = ?',
            [1]
        )->fetch(\PDO::FETCH_ASSOC);
        $this->assertSame('Miora', $user['first_name']);
        $this->assertSame('Ranaivo', $user['last_name']);
        $this->assertSame('miora.new@sample.test', $user['email']);
        $this->assertSame($passwordHash, $user['password_hash']);
        $this->assertSame('client', $user['role']);
    }

    public function testUpdateAllowsLegacyUserAccountWithoutChangingItsRole(): void
    {
        $this->insertUser('Tiana', 'User', 'legacy-user@sample.test', 'user');
        $app = $this->createApp([], [
            'csrf_token' => str_repeat('a', 64),
            'first_name' => 'Tiana',
            'last_name' => 'Updated',
            'email' => 'legacy-user@sample.test',
        ], 'POST');
        $app->expects($this->once())->method('redirect')->with('/customers/1');

        $this->createController($app)->update('1');

        $user = $this->db->runQuery(
            'SELECT last_name, role FROM users WHERE id = ?',
            [1]
        )->fetch(\PDO::FETCH_ASSOC);
        $this->assertSame('Updated', $user['last_name']);
        $this->assertSame('user', $user['role']);
    }

    public function testUpdateRejectsDuplicateEmail(): void
    {
        $this->insertUser('Miora', 'Rand', 'miora@sample.test');
        $this->insertUser('Jean', 'Razafy', 'jean@sample.test');
        $app = $this->createApp([], [
            'csrf_token' => str_repeat('a', 64),
            'first_name' => 'Miora',
            'last_name' => 'Rand',
            'email' => 'jean@sample.test',
        ], 'POST');
        $app->expects($this->once())
            ->method('render')
            ->with(
                'customers/form',
                $this->callback(static function (array $data): bool {
                    return $data['error'] === 'Un compte existe déjà avec cette adresse e-mail.';
                })
            );
        $app->expects($this->never())->method('redirect');

        $this->createController($app)->update('1');

        $email = $this->db->runQuery('SELECT email FROM users WHERE id = ?', [1])->fetchColumn();
        $this->assertSame('miora@sample.test', $email);
    }

    public function testUpdateInvalidatesResetTokenWhenEmailChanges(): void
    {
        $this->insertUser('Miora', 'Rand', 'miora@sample.test');
        $this->db->runQuery(
            'INSERT INTO password_reset_tokens (email, token_hash, expires_at) VALUES (?, ?, ?)',
            ['miora@sample.test', str_repeat('b', 64), 'expires']
        );
        $app = $this->createApp([], [
            'csrf_token' => str_repeat('a', 64),
            'first_name' => 'Miora',
            'last_name' => 'Rand',
            'email' => 'miora.new@sample.test',
        ], 'POST');
        $app->expects($this->once())->method('redirect')->with('/customers/1');

        $this->createController($app)->update('1');

        $this->assertSame('miora.new@sample.test', $this->db->runQuery('SELECT email FROM users')->fetchColumn());
        $this->assertSame(0, (int) $this->db->runQuery('SELECT COUNT(*) FROM password_reset_tokens')->fetchColumn());
    }

    public function testUpdateDoesNotChangeClientWhenCsrfTokenIsInvalid(): void
    {
        $this->insertUser('Miora', 'Rand', 'miora@sample.test');
        $app = $this->createApp([], [
            'csrf_token' => 'invalid',
            'first_name' => 'Miora',
            'last_name' => 'Changed',
            'email' => 'miora@sample.test',
        ], 'POST');
        $app->expects($this->once())->method('render');
        $app->expects($this->never())->method('redirect');

        $this->createController($app)->update('1');

        $lastName = $this->db->runQuery('SELECT last_name FROM users WHERE id = ?', [1])->fetchColumn();
        $this->assertSame('Rand', $lastName);
    }

    public function testDeleteMovesClientToTrashAfterValidCsrfCheck(): void
    {
        $this->insertUser('Miora', 'Rand', 'miora@sample.test');
        $app = $this->createApp([], ['csrf_token' => str_repeat('a', 64)], 'POST');
        $app->expects($this->once())->method('redirect')->with('/customers');

        $this->createController($app)->delete('1');

        $this->assertNotNull($this->db->runQuery('SELECT deleted_at FROM users WHERE id = 1')->fetchColumn());
        $this->assertSame(1, (int) $this->db->runQuery('SELECT COUNT(*) FROM users')->fetchColumn());
        $this->assertSame('Le client a été supprimé.', $this->session->get('customer_flash'));
    }

    public function testDeleteMovesLegacyUserAccountToTrash(): void
    {
        $this->insertUser('Tiana', 'User', 'legacy-user@sample.test', 'user');
        $app = $this->createApp([], ['csrf_token' => str_repeat('a', 64)], 'POST');
        $app->expects($this->once())->method('redirect')->with('/customers');

        $this->createController($app)->delete('1');

        $this->assertNotNull($this->db->runQuery('SELECT deleted_at FROM users WHERE id = 1')->fetchColumn());
    }

    public function testDeleteCannotRemoveAdminAccount(): void
    {
        $this->insertUser('Admin', 'Account', 'admin@sample.test', 'admin');
        $app = $this->createApp([], ['csrf_token' => str_repeat('a', 64)], 'POST');
        $app->expects($this->once())->method('halt')->with(404, 'Client introuvable.');
        $app->expects($this->never())->method('redirect');

        $this->createController($app)->delete('1');

        $this->assertSame(1, (int) $this->db->runQuery('SELECT COUNT(*) FROM users')->fetchColumn());
    }

    public function testDeleteRejectsInvalidCsrfToken(): void
    {
        $this->insertUser('Miora', 'Rand', 'miora@sample.test');
        $app = $this->createApp([], ['csrf_token' => 'invalid'], 'POST');
        $app->expects($this->once())
            ->method('halt')
            ->with(403, 'Votre session a expiré. Veuillez actualiser la page.');
        $app->expects($this->never())->method('redirect');

        $this->createController($app)->delete('1');

        $this->assertSame(1, (int) $this->db->runQuery('SELECT COUNT(*) FROM users')->fetchColumn());
    }

    public function testDeleteRetainsCustomerDataEvenWhenReferenced(): void
    {
        $this->insertUser('Miora', 'Rand', 'miora@sample.test');
        $this->db->runQuery(
            'CREATE TABLE user_references (
                user_id INTEGER NOT NULL REFERENCES users(id)
            )'
        );
        $this->db->runQuery('INSERT INTO user_references (user_id) VALUES (?)', [1]);
        $app = $this->createApp([], ['csrf_token' => str_repeat('a', 64)], 'POST');
        $app->expects($this->once())->method('redirect')->with('/customers');

        $this->createController($app)->delete('1');

        $this->assertNotNull($this->db->runQuery('SELECT deleted_at FROM users WHERE id = 1')->fetchColumn());
        $this->assertSame(1, (int) $this->db->runQuery('SELECT COUNT(*) FROM user_references')->fetchColumn());
    }

    private function insertUser(
        string $firstName,
        string $lastName,
        string $email,
        string $role = 'client',
        ?string $passwordHash = null
    ): void {
        $this->db->runQuery(
            'INSERT INTO users (
                first_name, last_name, email, password_hash, created_at, updated_at, role
             ) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $firstName,
                $lastName,
                $email,
                $passwordHash ?? password_hash('secure test password', PASSWORD_DEFAULT),
                gmdate('Y-m-d H:i:s'),
                gmdate('Y-m-d H:i:s'),
                $role,
            ]
        );
    }

    private function createController(Engine $app): CustomerController
    {
        return new CustomerController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        );
    }

    /**
     * @param array<string,string> $queryData
     * @param array<string,string> $postData
     * @return Engine&MockObject
     */
    private function createApp(array $queryData, array $postData = [], string $method = 'GET'): Engine
    {
        $request = new Request([
            'url' => '/customers',
            'base' => '',
            'method' => $method,
            'referrer' => '',
            'ip' => '127.0.0.1',
            'ajax' => false,
            'scheme' => 'https',
            'user_agent' => '',
            'type' => $method === 'POST' ? 'application/x-www-form-urlencoded' : 'text/html',
            'length' => strlen(http_build_query($postData)),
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
        $request->query->setData($queryData);

        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'render', 'redirect', 'halt'])
            ->getMock();
        $app->method('request')->willReturn($request);

        return $app;
    }
}
