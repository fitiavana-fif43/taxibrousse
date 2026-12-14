<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\AdminTripController;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Request;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class AdminTripControllerTest extends TestCase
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
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                origin TEXT NOT NULL,
                destination TEXT NOT NULL,
                departure_at TEXT NOT NULL,
                arrival_at TEXT,
                operator_name TEXT NOT NULL,
                vehicle_name TEXT NOT NULL,
                price INTEGER NOT NULL,
                capacity INTEGER NOT NULL,
                seats_available INTEGER NOT NULL,
                created_by INTEGER NOT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                deleted_at TEXT
            )'
        );
        $this->db->runQuery(
            'CREATE TABLE reservations (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                trip_id INTEGER NOT NULL,
                seats INTEGER NOT NULL,
                deleted_at TEXT
            )'
        );

        $this->sessionPath = sys_get_temp_dir() . '/flight-admin-trip-test-' . bin2hex(random_bytes(8));
        $this->session = new Session([
            'test_mode' => true,
            'test_session_id' => bin2hex(random_bytes(16)),
            'save_path' => $this->sessionPath,
            'prefix' => 'test_',
            'auto_commit' => false,
        ]);
        $this->session->set('auth_user_id', 1);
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

    public function testAdminCreatedTripIsStoredWithAllSeatsAvailable(): void
    {
        $departure = date('Y-m-d\TH:i', time() + 86400);
        $app = $this->createApp([
            'csrf_token' => str_repeat('a', 64),
            'origin' => 'Antananarivo',
            'destination' => 'Toamasina',
            'departure_at' => $departure,
            'arrival_at' => '',
            'operator_name' => 'Coopérative Test',
            'vehicle_name' => 'Minibus',
            'price' => '45000',
            'capacity' => '18',
        ]);
        $app->expects($this->once())->method('redirect')->with('/admin/trajets');

        (new AdminTripController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        ))->create();

        $trip = $this->db->runQuery(
            'SELECT origin, destination, price, capacity, seats_available, created_by FROM trips'
        )->fetch(\PDO::FETCH_ASSOC);
        $this->assertIsArray($trip);
        $this->assertSame('Antananarivo', $trip['origin']);
        $this->assertSame('Toamasina', $trip['destination']);
        $this->assertSame(45000, (int) $trip['price']);
        $this->assertSame(18, (int) $trip['capacity']);
        $this->assertSame(18, (int) $trip['seats_available']);
        $this->assertSame(1, (int) $trip['created_by']);
    }

    public function testCapacityCannotBeReducedBelowExistingReservations(): void
    {
        $departure = date('Y-m-d H:i:s', time() + 86400);
        $this->db->runQuery(
            'INSERT INTO trips (
                origin, destination, departure_at, arrival_at, operator_name, vehicle_name,
                price, capacity, seats_available, created_by, created_at, updated_at
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                'Antananarivo',
                'Toamasina',
                $departure,
                null,
                'Coopérative Test',
                'Minibus',
                45000,
                3,
                1,
                1,
                $departure,
                $departure,
            ]
        );
        $this->db->runQuery('INSERT INTO reservations (trip_id, seats) VALUES (?, ?)', [1, 2]);

        $app = $this->createApp([
            'csrf_token' => str_repeat('a', 64),
            'origin' => 'Antananarivo',
            'destination' => 'Toamasina',
            'departure_at' => date('Y-m-d\TH:i', time() + 86400),
            'arrival_at' => '',
            'operator_name' => 'Coopérative Test',
            'vehicle_name' => 'Minibus',
            'price' => '45000',
            'capacity' => '1',
        ]);
        $app->expects($this->once())->method('render')->with(
            'admin/trips/form',
            $this->callback(static function (array $data): bool {
                return strpos($data['error'], 'déjà réservées') !== false;
            })
        );
        $app->expects($this->never())->method('redirect');

        (new AdminTripController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        ))->update(1);

        $this->assertSame(3, (int) $this->db->runQuery('SELECT capacity FROM trips WHERE id = ?', [1])->fetchColumn());
    }

    /**
     * @param array<string,string> $postData
     * @return Engine&MockObject
     */
    private function createApp(array $postData): Engine
    {
        $request = new Request([
            'url' => '/admin/trajets',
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
