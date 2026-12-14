<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\ReservationController;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Request;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ReservationControllerTest extends TestCase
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
            'CREATE TABLE users (id INTEGER PRIMARY KEY, email TEXT NOT NULL, role TEXT NOT NULL)'
        );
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
            'CREATE TABLE reservations (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                reference TEXT NOT NULL UNIQUE,
                request_token_hash TEXT NOT NULL UNIQUE,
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
            'INSERT INTO users (id, email, role) VALUES (?, ?, ?)',
            [7, 'client@example.test', 'client']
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

        $this->sessionPath = sys_get_temp_dir() . '/flight-reservation-test-' . bin2hex(random_bytes(8));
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

    public function testReservationIsSavedAndAvailableSeatsAreDecremented(): void
    {
        $requestToken = str_repeat('b', 64);
        $app = $this->createApp([
            'csrf_token' => str_repeat('a', 64),
            'request_token' => $requestToken,
            'seats' => '2',
        ]);
        $app->expects($this->once())->method('redirect')->with('/mes-reservations');

        (new ReservationController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        ))->create(1);

        $reservation = $this->db->runQuery(
            'SELECT user_id, trip_id, seats, unit_price, request_token_hash, status FROM reservations'
        )->fetch(\PDO::FETCH_ASSOC);
        $trip = $this->db->runQuery('SELECT seats_available FROM trips WHERE id = ?', [1])->fetchColumn();

        $this->assertIsArray($reservation);
        $this->assertSame(7, (int) $reservation['user_id']);
        $this->assertSame(1, (int) $reservation['trip_id']);
        $this->assertSame(2, (int) $reservation['seats']);
        $this->assertSame(45000, (int) $reservation['unit_price']);
        $this->assertSame(hash('sha256', $requestToken), $reservation['request_token_hash']);
        $this->assertSame('pending', $reservation['status']);
        $this->assertSame(1, (int) $trip);
    }

    public function testRepeatedSubmissionDoesNotCreateAnotherReservation(): void
    {
        $requestToken = str_repeat('c', 64);
        $postData = [
            'csrf_token' => str_repeat('a', 64),
            'request_token' => $requestToken,
            'seats' => '1',
        ];
        $app = $this->createApp($postData);
        $app->expects($this->exactly(2))->method('redirect')->with('/mes-reservations');
        $controller = new ReservationController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        );

        $controller->create(1);
        $controller->create(1);

        $count = $this->db->runQuery('SELECT COUNT(*) FROM reservations')->fetchColumn();
        $available = $this->db->runQuery('SELECT seats_available FROM trips WHERE id = ?', [1])->fetchColumn();
        $this->assertSame(1, (int) $count);
        $this->assertSame(2, (int) $available);
    }

    public function testReservationCannotExceedAvailableSeats(): void
    {
        $this->db->runQuery('UPDATE trips SET seats_available = 1 WHERE id = ?', [1]);
        $app = $this->createApp([
            'csrf_token' => str_repeat('a', 64),
            'request_token' => str_repeat('d', 64),
            'seats' => '2',
        ]);
        $app->expects($this->once())->method('render')->with(
            'reservation',
            $this->callback(static function (array $data): bool {
                return strpos($data['error'], 'places') !== false;
            })
        );
        $app->expects($this->never())->method('redirect');

        (new ReservationController(
            $app,
            $this->db,
            $this->session,
            new Config(['app' => ['base_url' => '/']])
        ))->create(1);

        $this->assertSame(0, (int) $this->db->runQuery('SELECT COUNT(*) FROM reservations')->fetchColumn());
        $this->assertSame(1, (int) $this->db->runQuery('SELECT seats_available FROM trips WHERE id = ?', [1])->fetchColumn());
    }

    /**
     * @param array<string,string> $postData
     * @return Engine&MockObject
     */
    private function createApp(array $postData): Engine
    {
        $request = new Request([
            'url' => '/reservation/1',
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
