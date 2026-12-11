<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\AdminReservationController;
use flight\database\SimplePdo;
use flight\Engine;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class AdminReservationControllerTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->runQuery(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY,
                first_name TEXT NOT NULL,
                last_name TEXT NOT NULL,
                email TEXT NOT NULL,
                role TEXT NOT NULL
            )'
        );
        $this->db->runQuery(
            'CREATE TABLE trips (
                id INTEGER PRIMARY KEY,
                origin TEXT NOT NULL,
                destination TEXT NOT NULL,
                departure_at TEXT NOT NULL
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
                created_at TEXT NOT NULL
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
                    && (int) $data['reservations'][0]['unit_price'] === 50000
                    && $data['reservations'][1]['reference'] === 'TB-CLIENT-1';
            })
        );

        (new AdminReservationController($app, $this->db))->index();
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

        (new AdminReservationController($app, $this->db))->index();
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
}
