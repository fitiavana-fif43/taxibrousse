<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\ClientPagesController;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ClientPagesControllerTest extends TestCase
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
            'CREATE TABLE trips (
                id INTEGER PRIMARY KEY,
                origin TEXT NOT NULL,
                destination TEXT NOT NULL,
                departure_at TEXT NOT NULL,
                arrival_at TEXT,
                operator_name TEXT NOT NULL,
                vehicle_name TEXT NOT NULL,
                price INTEGER NOT NULL,
                capacity INTEGER NOT NULL,
                seats_available INTEGER NOT NULL,
                deleted_at TEXT
            )'
        );
        $this->db->runQuery(
            'INSERT INTO trips (
                id, origin, destination, departure_at, arrival_at, operator_name,
                vehicle_name, price, capacity, seats_available
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                1,
                'Antananarivo',
                'Toamasina',
                date('Y-m-d H:i:s', time() + 3600),
                null,
                'Coopérative Test',
                'Minibus',
                45000,
                18,
                3,
            ]
        );
        $this->db->runQuery(
            'INSERT INTO trips (
                id, origin, destination, departure_at, arrival_at, operator_name,
                vehicle_name, price, capacity, seats_available
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                2,
                'Antananarivo',
                'Fianarantsoa',
                date('Y-m-d H:i:s', time() - 3600),
                null,
                'Coopérative Test',
                'Minibus',
                55000,
                18,
                5,
            ]
        );
        $this->db->runQuery(
            'INSERT INTO trips (
                id, origin, destination, departure_at, arrival_at, operator_name,
                vehicle_name, price, capacity, seats_available
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                3,
                'Antananarivo',
                'Mahajanga',
                date('Y-m-d H:i:s', time() + 7200),
                null,
                'Coopérative Test',
                'Minibus',
                60000,
                18,
                0,
            ]
        );

        $this->sessionPath = sys_get_temp_dir() . '/flight-client-pages-test-' . bin2hex(random_bytes(8));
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

    public function testHomeAndTripsRenderAvailableDatabaseTrips(): void
    {
        $app = $this->createApp();
        $app->expects($this->exactly(2))->method('render')->withConsecutive(
            [
                'home',
                $this->callback(static function (array $data): bool {
                    return count($data['trajets']) === 1
                        && $data['trajets'][0]['origin'] === 'Antananarivo';
                }),
            ],
            [
                'trajets',
                $this->callback(static function (array $data): bool {
                    return count($data['trajets']) === 1
                        && (int) $data['trajets'][0]['seats_available'] === 3;
                }),
            ]
        );

        $controller = new ClientPagesController($app, $this->db, $this->session);
        $controller->home();
        $controller->trips();
    }

    public function testTripDetailsAndReservationUseDatabaseTrip(): void
    {
        $this->session->set('csrf_token', str_repeat('a', 64));
        $app = $this->createApp();
        $app->expects($this->exactly(2))->method('render')->withConsecutive(
            [
                'trajet-details',
                $this->callback(static function (array $data): bool {
                    return (int) $data['trajet']['id'] === 1
                        && $data['trajet']['destination'] === 'Toamasina';
                }),
            ],
            [
                'reservation',
                $this->callback(static function (array $data): bool {
                    return (int) $data['trajet']['id'] === 1
                        && strlen($data['request_token']) === 64
                        && $data['csrf_token'] === str_repeat('a', 64);
                }),
            ]
        );

        $controller = new ClientPagesController($app, $this->db, $this->session);
        $controller->tripDetails('1');
        $controller->reservation(1);
    }

    public function testUnknownTripReturnsNotFound(): void
    {
        $app = $this->createApp();
        $app->expects($this->once())->method('halt')->with(404, 'Trajet introuvable.');
        $app->expects($this->never())->method('render');

        (new ClientPagesController($app, $this->db, $this->session))->tripDetails('unknown');
    }

    public function testDeletedTripIsNotShownToClients(): void
    {
        $this->db->runQuery(
            'UPDATE trips SET deleted_at = ? WHERE id = ?',
            [gmdate('Y-m-d H:i:s'), 1]
        );
        $app = $this->createApp();
        $app->expects($this->once())->method('halt')->with(404, 'Trajet introuvable.');
        $app->expects($this->never())->method('render');

        (new ClientPagesController($app, $this->db, $this->session))->tripDetails(1);
    }

    /**
     * @return Engine&MockObject
     */
    private function createApp(): Engine
    {
        return $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['render', 'halt'])
            ->getMock();
    }
}
