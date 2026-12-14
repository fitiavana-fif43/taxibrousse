<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\TrashController;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Request;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class TrashControllerTest extends TestCase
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
        $this->db->exec(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY,
                first_name TEXT NOT NULL,
                last_name TEXT NOT NULL,
                email TEXT NOT NULL,
                role TEXT NOT NULL,
                deleted_at TEXT
            )'
        );
        $this->db->exec(
            'CREATE TABLE trips (
                id INTEGER PRIMARY KEY,
                origin TEXT NOT NULL,
                destination TEXT NOT NULL,
                capacity INTEGER NOT NULL,
                seats_available INTEGER NOT NULL,
                created_by INTEGER NOT NULL DEFAULT 99,
                deleted_at TEXT
            )'
        );
        $this->db->exec(
            'CREATE TABLE reservations (
                id INTEGER PRIMARY KEY,
                reference TEXT NOT NULL,
                user_id INTEGER NOT NULL,
                trip_id INTEGER NOT NULL,
                seats INTEGER NOT NULL,
                deleted_at TEXT
            )'
        );
        $this->db->exec(
            'CREATE TABLE categories (
                id INTEGER PRIMARY KEY,
                name TEXT NOT NULL,
                deleted_at TEXT
            )'
        );
        $this->db->exec(
            'CREATE TABLE trash_audit_log (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                action TEXT NOT NULL,
                item_type TEXT NOT NULL,
                item_id INTEGER NOT NULL,
                item_label TEXT NOT NULL,
                actor_user_id INTEGER,
                actor_email TEXT NOT NULL,
                created_at TEXT NOT NULL
            )'
        );
        $this->db->exec(
            'INSERT INTO users (id, first_name, last_name, email, role, deleted_at)
             VALUES (1, \'Miora\', \'Rand\', \'miora@example.test\', \'client\', \'2026-12-10 10:00:00\')'
        );
        $this->db->exec(
            'INSERT INTO trips (id, origin, destination, capacity, seats_available, deleted_at)
             VALUES (1, \'Tana\', \'Toamasina\', 4, 2, NULL)'
        );
        $this->db->exec(
            'INSERT INTO reservations (id, reference, user_id, trip_id, seats, deleted_at)
             VALUES (1, \'TB-123\', 1, 1, 2, \'2026-12-10 10:00:00\')'
        );
        $this->db->exec(
            'INSERT INTO categories (id, name, deleted_at)
             VALUES (1, \'Archives\', \'2026-12-10 10:00:00\')'
        );

        $this->sessionPath = sys_get_temp_dir() . '/flight-trash-test-' . bin2hex(random_bytes(8));
        $this->session = new Session([
            'test_mode' => true,
            'test_session_id' => bin2hex(random_bytes(16)),
            'save_path' => $this->sessionPath,
            'prefix' => 'test_',
            'auto_commit' => false,
        ]);
        $this->session->set('csrf_token', str_repeat('a', 64));
        $this->session->set('auth_role', 'admin');
        $this->session->set('auth_user_id', 99);
        $this->session->set('auth_email', 'admin@example.test');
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

    public function testIndexListsDeletedItemsAcrossSupportedTypes(): void
    {
        $app = $this->createApp();
        $app->expects($this->once())->method('render')->with(
            'admin/trash/index',
            $this->callback(static function (array $data): bool {
                $kinds = array_column($data['items'], 'kind');
                return count($kinds) === 3
                    && in_array('reservation', $kinds, true)
                    && in_array('customer', $kinds, true)
                    && in_array('category', $kinds, true);
            })
        );

        $this->createController($app)->index();
    }

    public function testRestoringReservationConsumesItsSeatsAgain(): void
    {
        $this->db->exec('UPDATE users SET deleted_at = NULL WHERE id = 1');
        $app = $this->createApp(['csrf_token' => str_repeat('a', 64)]);
        $app->expects($this->once())->method('redirect')->with('/admin/corbeille');

        $this->createController($app)->restore('reservation', '1');

        $this->assertNull($this->db->runQuery('SELECT deleted_at FROM reservations WHERE id = 1')->fetchColumn());
        $this->assertSame(0, (int) $this->db->runQuery('SELECT seats_available FROM trips WHERE id = 1')->fetchColumn());
        $entry = $this->db->runQuery('SELECT action, item_type, actor_email FROM trash_audit_log')->fetch(\PDO::FETCH_ASSOC);
        $this->assertSame('restore', $entry['action']);
        $this->assertSame('reservation', $entry['item_type']);
        $this->assertSame('admin@example.test', $entry['actor_email']);
    }

    public function testReservationRestoreFailsWhenItsTripIsStillInTrash(): void
    {
        $this->db->exec('UPDATE trips SET deleted_at = \'2026-12-10 10:00:00\' WHERE id = 1');
        $app = $this->createApp(['csrf_token' => str_repeat('a', 64)]);
        $app->expects($this->once())->method('redirect')->with('/admin/corbeille');

        $this->createController($app)->restore('reservation', '1');

        $this->assertNotNull($this->db->runQuery('SELECT deleted_at FROM reservations WHERE id = 1')->fetchColumn());
        $this->assertSame(
            'Restaurez d’abord le trajet associé à cette réservation.',
            $this->session->get('trash_error')
        );
    }

    public function testRestoringCustomerMakesItAvailableAgain(): void
    {
        $app = $this->createApp(['csrf_token' => str_repeat('a', 64)]);
        $app->expects($this->once())->method('redirect')->with('/admin/corbeille');

        $this->createController($app)->restore('customer', '1');

        $this->assertNull($this->db->runQuery('SELECT deleted_at FROM users WHERE id = 1')->fetchColumn());
        $this->assertSame(
            'restore',
            $this->db->runQuery('SELECT action FROM trash_audit_log')->fetchColumn()
        );
    }

    public function testManagerTrashShowsOnlyCategories(): void
    {
        $this->session->set('auth_role', 'manager');
        $app = $this->createApp();
        $app->expects($this->once())->method('render')->with(
            'admin/trash/index',
            $this->callback(static function (array $data): bool {
                return count($data['items']) === 1 && $data['items'][0]['kind'] === 'category';
            })
        );

        $this->createController($app)->index();
    }

    public function testManagerCannotRestoreNonCategoryItem(): void
    {
        $this->session->set('auth_role', 'manager');
        $app = $this->createApp(['csrf_token' => str_repeat('a', 64)]);
        $app->expects($this->once())->method('halt')->with(403, 'Vous ne pouvez restaurer que les catégories.');

        $this->createController($app)->restore('customer', '1');
    }

    public function testAdminCanPermanentlyDeleteTrashItemAndItIsLogged(): void
    {
        $app = $this->createApp(['csrf_token' => str_repeat('a', 64)]);
        $app->expects($this->once())->method('redirect')->with('/admin/corbeille');

        $this->createController($app)->permanentlyDelete('reservation', '1');

        $this->assertSame(0, (int) $this->db->runQuery('SELECT COUNT(*) FROM reservations WHERE id = 1')->fetchColumn());
        $entry = $this->db->runQuery(
            'SELECT action, item_type, item_id, item_label FROM trash_audit_log'
        )->fetch(\PDO::FETCH_ASSOC);
        $this->assertSame('permanent_delete', $entry['action']);
        $this->assertSame('reservation', $entry['item_type']);
        $this->assertSame(1, (int) $entry['item_id']);
        $this->assertSame('TB-123', $entry['item_label']);
    }

    public function testManagerCannotPermanentlyDeleteCategory(): void
    {
        $this->session->set('auth_role', 'manager');
        $app = $this->createApp(['csrf_token' => str_repeat('a', 64)]);
        $app->expects($this->once())
            ->method('halt')
            ->with(403, 'La suppression définitive est réservée à l’administrateur.');

        $this->createController($app)->permanentlyDelete('category', '1');

        $this->assertSame(1, (int) $this->db->runQuery('SELECT COUNT(*) FROM categories WHERE id = 1')->fetchColumn());
    }

    public function testPermanentTripDeletionIsBlockedUntilLinkedReservationsAreRemoved(): void
    {
        $this->db->exec('UPDATE trips SET deleted_at = \'2026-12-10 10:00:00\' WHERE id = 1');
        $app = $this->createApp(['csrf_token' => str_repeat('a', 64)]);
        $app->expects($this->once())->method('redirect')->with('/admin/corbeille');

        $this->createController($app)->permanentlyDelete('trip', '1');

        $this->assertSame(1, (int) $this->db->runQuery('SELECT COUNT(*) FROM trips WHERE id = 1')->fetchColumn());
        $this->assertStringContainsString('lié à des réservations', (string) $this->session->get('trash_error'));
        $this->assertSame(0, (int) $this->db->runQuery('SELECT COUNT(*) FROM trash_audit_log')->fetchColumn());
    }

    public function testReservationRestoreRequiresItsCustomerToBeRestoredFirst(): void
    {
        $this->db->exec('UPDATE trips SET seats_available = 4 WHERE id = 1');
        $app = $this->createApp(['csrf_token' => str_repeat('a', 64)]);
        $app->expects($this->once())->method('redirect')->with('/admin/corbeille');

        $this->createController($app)->restore('reservation', '1');

        $this->assertNotNull($this->db->runQuery('SELECT deleted_at FROM reservations WHERE id = 1')->fetchColumn());
        $this->assertSame(
            'Restaurez d’abord le client associé à cette réservation.',
            $this->session->get('trash_error')
        );
    }

    private function createController(Engine $app): TrashController
    {
        return new TrashController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        );
    }

    /**
     * @param array<string,string> $postData
     * @return Engine&MockObject
     */
    private function createApp(array $postData = []): Engine
    {
        $request = new Request([
            'url' => '/admin/corbeille',
            'base' => '',
            'method' => $postData === [] ? 'GET' : 'POST',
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
            ->addMethods(['request', 'render', 'redirect', 'halt'])
            ->getMock();
        $app->method('request')->willReturn($request);

        return $app;
    }
}
