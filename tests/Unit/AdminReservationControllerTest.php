<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\AdminReservationController;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use flight\net\Request;
use flight\util\Collection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class AdminReservationControllerTest extends TestCase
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
                email TEXT NOT NULL,
                role TEXT NOT NULL,
                deleted_at TEXT
            )'
        );
        $this->db->runQuery(
            'CREATE TABLE trips (
                id INTEGER PRIMARY KEY,
                origin TEXT NOT NULL,
                destination TEXT NOT NULL,
                departure_at TEXT NOT NULL,
                capacity INTEGER NOT NULL DEFAULT 20,
                seats_available INTEGER NOT NULL DEFAULT 20,
                deleted_at TEXT
            )'
        );
        $this->db->runQuery(
            'CREATE TABLE reservations (
                id INTEGER PRIMARY KEY,
                reference TEXT NOT NULL,
                user_id INTEGER NOT NULL,
                trip_id INTEGER NOT NULL,
                seats INTEGER NOT NULL,
                unit_price INTEGER NOT NULL,
                created_at TEXT NOT NULL,
                deleted_at TEXT,
                status TEXT NOT NULL DEFAULT \'pending\'
            )'
        );
        $this->db->runQuery(
            'INSERT INTO users (id, first_name, last_name, email, role) VALUES
                (1, ?, ?, ?, ?),
                (2, ?, ?, ?, ?),
                (3, ?, ?, ?, ?)',
            [
                'Miora', 'Client', 'miora@example.test', 'client',
                'Lova', 'Client', 'lova@example.test', 'client',
                'Admin', 'Account', 'admin@example.test', 'admin',
            ]
        );
        $this->sessionPath = sys_get_temp_dir() . '/flight-admin-reservation-test-' . bin2hex(random_bytes(8));
        $this->session = new Session([
            'test_mode' => true,
            'test_session_id' => bin2hex(random_bytes(16)),
            'save_path' => $this->sessionPath,
            'prefix' => 'test_',
            'auto_commit' => false,
        ]);
        $this->session->set('csrf_token', str_repeat('a', 64));
        $this->db->runQuery(
            'INSERT INTO trips (id, origin, destination, departure_at) VALUES
                (1, ?, ?, ?),
                (2, ?, ?, ?)',
            [
                'Antananarivo', 'Toamasina', '2026-12-15 08:00:00',
                'Antsirabe', 'Fianarantsoa', '2026-12-16 09:00:00',
            ]
        );
        $this->db->runQuery(
            'INSERT INTO reservations (id, reference, user_id, trip_id, seats, unit_price, created_at) VALUES
                (1, ?, 1, 1, 2, 45000, ?),
                (2, ?, 2, 2, 1, 50000, ?),
                (3, ?, 3, 1, 1, 45000, ?)',
            [
                'TB-CLIENT-1', '2026-12-10 08:00:00',
                'TB-CLIENT-2', '2026-12-11 08:00:00',
                'TB-ADMIN-1', '2026-12-12 08:00:00',
            ]
        );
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

    public function testIndexListsAllClientReservationsAndOmitsAdminReservations(): void
    {
        $app = $this->createApp();
        $app->expects($this->once())->method('render')->with(
            'admin/reservations/index',
            $this->callback(static function (array $data): bool {
                return $data['reservation_count'] === 2
                    && $data['reservations'][0]['reference'] === 'TB-CLIENT-2'
                    && $data['reservations'][0]['first_name'] === 'Lova'
                    && $data['reservations'][0]['email'] === 'lova@example.test'
                    && $data['reservations'][0]['origin'] === 'Antsirabe'
                    && $data['reservations'][0]['status'] === 'pending'
                    && (int) $data['reservations'][0]['unit_price'] === 50000
                    && $data['reservations'][1]['reference'] === 'TB-CLIENT-1';
            })
        );

        (new AdminReservationController($app, $this->db, $this->session, $this->config()))->index();
    }

    public function testIndexRendersAnEmptyListWhenThereAreNoReservations(): void
    {
        $this->db->runQuery('DELETE FROM reservations');
        $app = $this->createApp();
        $app->expects($this->once())->method('render')->with(
            'admin/reservations/index',
            $this->callback(static function (array $data): bool {
                return $data['reservation_count'] === 0 && $data['reservations'] === [];
            })
        );

        (new AdminReservationController($app, $this->db, $this->session, $this->config()))->index();
    }

    public function testDeleteMovesReservationToTrashAndRestoresItsSeats(): void
    {
        $this->db->runQuery('UPDATE trips SET capacity = 20, seats_available = 18 WHERE id = 1');
        $app = $this->createRequestApp(['csrf_token' => str_repeat('a', 64)]);
        $app->expects($this->once())->method('redirect')->with('/admin/reservations');

        (new AdminReservationController($app, $this->db, $this->session, $this->config()))->delete(1);

        $this->assertNotNull($this->db->runQuery('SELECT deleted_at FROM reservations WHERE id = 1')->fetchColumn());
        $this->assertSame(20, (int) $this->db->runQuery('SELECT seats_available FROM trips WHERE id = 1')->fetchColumn());
    }

    public function testAdminConfirmsPendingReservation(): void
    {
        $app = $this->createRequestApp(['csrf_token' => str_repeat('a', 64)]);
        $app->expects($this->once())->method('redirect')->with('/admin/reservations');

        (new AdminReservationController($app, $this->db, $this->session, $this->config()))->confirm(1);

        $this->assertSame(
            'confirmed',
            $this->db->runQuery('SELECT status FROM reservations WHERE id = ?', [1])->fetchColumn()
        );
        $this->assertSame('La réservation a été confirmée.', $this->session->get('admin_reservation_notice'));
    }

    public function testAdminCannotConfirmAnAlreadyConfirmedReservationAgain(): void
    {
        $this->db->runQuery('UPDATE reservations SET status = ? WHERE id = ?', ['confirmed', 1]);
        $app = $this->createRequestApp(['csrf_token' => str_repeat('a', 64)]);
        $app->expects($this->once())->method('redirect')->with('/admin/reservations');

        (new AdminReservationController($app, $this->db, $this->session, $this->config()))->confirm(1);

        $this->assertSame(
            'Cette réservation est introuvable, supprimée ou déjà confirmée.',
            $this->session->get('admin_reservation_error')
        );
    }

    /**
     * @return Engine&MockObject
     */
    private function createApp(): Engine
    {
        return $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['render'])
            ->getMock();
    }

    /**
     * @param array<string,string> $postData
     * @return Engine&MockObject
     */
    private function createRequestApp(array $postData): Engine
    {
        $request = new Request([
            'url' => '/admin/reservations/1/delete',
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

    private function config(): Config
    {
        return new Config(['app' => ['base_url' => '/']]);
    }
}
