<?php

declare(strict_types=1);

namespace App\Controller;

use flight\database\SimplePdo;
use flight\Engine;
use PDO;

class AdminReservationController
{
    /** @var Engine */
    private $app;

    /** @var SimplePdo */
    private $db;

    public function __construct(Engine $app, SimplePdo $db)
    {
        $this->app = $app;
        $this->db = $db;
    }

    public function index(): void
    {
        $reservations = $this->db->runQuery(
            'SELECT r.reference, r.seats, r.unit_price, r.created_at,
                    u.first_name, u.last_name, u.email,
                    t.origin, t.destination, t.departure_at
             FROM reservations r
             JOIN users u ON u.id = r.user_id
             JOIN trips t ON t.id = r.trip_id
             WHERE u.role = ?
             ORDER BY r.created_at DESC, r.id DESC',
            ['client']
        )->fetchAll(PDO::FETCH_ASSOC);

        $this->app->render('admin/reservations/index', [
            'reservations' => $reservations,
            'reservation_count' => count($reservations),
        ]);
    }
}
