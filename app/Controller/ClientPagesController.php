<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\CsrfToken;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use PDO;

class ClientPagesController
{
    /** @var Engine */
    private $app;

    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    public function __construct(Engine $app, SimplePdo $db, Session $session)
    {
        $this->app = $app;
        $this->db = $db;
        $this->session = $session;
    }

    public function home(): void
    {
        $this->app->render('home', [
            'trajets' => $this->availableTrips(3),
            'auth_role' => $this->currentRole(),
            'csrf_token' => CsrfToken::ensure($this->session),
        ]);
    }

    public function trips(): void
    {
        $this->app->render('trajets', [
            'trajets' => $this->availableTrips(),
            'auth_role' => $this->currentRole(),
            'csrf_token' => CsrfToken::ensure($this->session),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function tripDetails($id): void
    {
        $trajet = $this->findTrip($id);
        if ($trajet === null) {
            $this->app->halt(404, 'Trajet introuvable.');
            return;
        }

        $this->app->render('trajet-details', [
            'trajet' => $trajet,
            'auth_role' => $this->currentRole(),
            'csrf_token' => CsrfToken::ensure($this->session),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function reservation($id): void
    {
        $trajet = $this->findTrip($id);
        if ($trajet === null) {
            $this->app->halt(404, 'Trajet introuvable.');
            return;
        }

        $error = null;
        if ((int) $trajet['seats_available'] < 1 || (string) $trajet['departure_at'] < date('Y-m-d H:i:s')) {
            $error = 'Ce trajet n’est plus disponible à la réservation.';
        }

        $this->app->render('reservation', [
            'trajet' => $trajet,
            'csrf_token' => CsrfToken::ensure($this->session),
            'request_token' => bin2hex(random_bytes(32)),
            'error' => $error,
            'auth_role' => $this->currentRole(),
        ]);
    }

    /**
     * @param int|null $limit
     * @return array<int,array<string,mixed>>
     */
    private function availableTrips(?int $limit = null): array
    {
        $sql = 'SELECT id, origin, destination, departure_at, arrival_at, operator_name,
                       vehicle_name, price, capacity, seats_available
                FROM trips
                WHERE deleted_at IS NULL AND departure_at >= ? AND seats_available > 0
                ORDER BY departure_at ASC';
        if ($limit !== null) {
            $sql .= ' LIMIT ' . $limit;
        }

        return $this->db->runQuery($sql, [date('Y-m-d H:i:s')])->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @param mixed $id
     * @return array<string,mixed>|null
     */
    private function findTrip($id): ?array
    {
        if (!is_string($id) && !is_int($id)) {
            return null;
        }

        $tripId = filter_var((string) $id, FILTER_VALIDATE_INT);
        if (!is_int($tripId) || $tripId < 1) {
            return null;
        }

        $trip = $this->db->runQuery(
            'SELECT id, origin, destination, departure_at, arrival_at, operator_name,
                    vehicle_name, price, capacity, seats_available
             FROM trips
             WHERE id = ? AND deleted_at IS NULL',
            [$tripId]
        )->fetch(PDO::FETCH_ASSOC);

        return is_array($trip) ? $trip : null;
    }

    private function currentRole(): ?string
    {
        $role = $this->session->get('auth_role');
        return is_string($role) ? $role : null;
    }
}
