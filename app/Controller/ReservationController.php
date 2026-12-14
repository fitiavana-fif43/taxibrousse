<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Config;
use App\Utils\CsrfToken;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use PDO;
use PDOException;

class ReservationController
{
    /** @var Engine */
    private $app;

    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /** @var Config */
    private $config;

    public function __construct(Engine $app, SimplePdo $db, Session $session, Config $config)
    {
        $this->app = $app;
        $this->db = $db;
        $this->session = $session;
        $this->config = $config;
    }

    /**
     * @param string|int $id
     */
    public function create($id): void
    {
        $tripId = $this->normalizeId($id);
        if ($tripId === null) {
            $this->app->halt(404, 'Trajet introuvable.');
            return;
        }

        $trip = $this->findTrip($tripId);
        if (!is_array($trip)) {
            $this->app->halt(404, 'Trajet introuvable.');
            return;
        }

        $requestToken = $this->postValue('request_token');
        if (!$this->hasValidCsrfToken()) {
            $this->renderBooking($trip, 'Votre session a expiré. Veuillez réessayer.', $requestToken);
            return;
        }

        $seats = filter_var($this->postValue('seats'), FILTER_VALIDATE_INT);
        if (!is_int($seats) || $seats < 1) {
            $this->renderBooking($trip, 'Choisissez un nombre de places valide.', $requestToken);
            return;
        }

        if (preg_match('/^[a-f0-9]{64}$/', $requestToken) !== 1) {
            $this->renderBooking($trip, 'Le formulaire a expiré. Rechargez la page puis réessayez.', bin2hex(random_bytes(32)));
            return;
        }

        $userId = $this->currentUserId();
        if ($userId === null) {
            $this->app->redirect($this->config->baseUrl() . 'login');
            return;
        }

        $requestTokenHash = hash('sha256', $requestToken);
        $existing = $this->db->runQuery(
            'SELECT id FROM reservations WHERE request_token_hash = ? AND user_id = ?',
            [$requestTokenHash, $userId]
        )->fetch(PDO::FETCH_ASSOC);
        if (is_array($existing)) {
            $this->app->redirect($this->config->baseUrl() . 'mes-reservations');
            return;
        }

        try {
            $this->db->beginTransaction();

            $lockQuery = 'SELECT price, seats_available, departure_at FROM trips
                          WHERE id = ? AND deleted_at IS NULL';
            if ($this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $lockQuery .= ' FOR UPDATE';
            }
            $lockedTrip = $this->db->runQuery($lockQuery, [$tripId])->fetch(PDO::FETCH_ASSOC);

            if (!is_array($lockedTrip)) {
                $this->db->rollBack();
                $this->app->halt(404, 'Trajet introuvable.');
                return;
            }

            if ((string) $lockedTrip['departure_at'] < date('Y-m-d H:i:s')) {
                $this->db->rollBack();
                $this->renderBooking($trip, 'Ce trajet n’est plus disponible à la réservation.', $requestToken);
                return;
            }

            if ((int) $lockedTrip['seats_available'] < $seats) {
                $this->db->rollBack();
                $this->renderBooking($trip, 'Il ne reste pas assez de places pour ce trajet.', $requestToken);
                return;
            }

            $update = $this->db->runQuery(
                'UPDATE trips
                 SET seats_available = seats_available - ?
                 WHERE id = ? AND seats_available >= ? AND departure_at >= ?',
                [$seats, $tripId, $seats, date('Y-m-d H:i:s')]
            );
            if ($update->rowCount() !== 1) {
                $this->db->rollBack();
                $this->renderBooking($trip, 'Les places disponibles viennent de changer. Veuillez réessayer.', $requestToken);
                return;
            }

            $this->db->runQuery(
                'INSERT INTO reservations (
                    reference, request_token_hash, user_id, trip_id, seats, unit_price, created_at, status
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    'TB-' . strtoupper(bin2hex(random_bytes(6))),
                    $requestTokenHash,
                    $userId,
                    $tripId,
                    $seats,
                    (int) $lockedTrip['price'],
                    date('Y-m-d H:i:s'),
                    'pending',
                ]
            );

            $this->db->commit();
        } catch (PDOException $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($this->isUniqueViolation($exception)) {
                $duplicate = $this->db->runQuery(
                    'SELECT id FROM reservations WHERE request_token_hash = ? AND user_id = ?',
                    [$requestTokenHash, $userId]
                )->fetch(PDO::FETCH_ASSOC);
                if (is_array($duplicate)) {
                    $this->app->redirect($this->config->baseUrl() . 'mes-reservations');
                    return;
                }
            }
            error_log('Reservation creation failed: ' . $exception->getMessage());
            $this->renderBooking($trip, 'Impossible d’enregistrer la réservation pour le moment.', bin2hex(random_bytes(32)));
            return;
        }

        $this->session->set(
            'reservation_notice',
            'Votre demande est enregistrée. Elle sera confirmée par l’administrateur.'
        );
        $this->app->redirect($this->config->baseUrl() . 'mes-reservations');
    }

    public function index(): void
    {
        $this->renderReservations(false);
    }

    public function history(): void
    {
        $this->renderReservations(true);
    }

    private function renderReservations(bool $history): void
    {
        $userId = $this->currentUserId();
        if ($userId === null) {
            $this->app->redirect($this->config->baseUrl() . 'login');
            return;
        }

        $comparison = $history ? '<' : '>=';
        $reservations = $this->db->runQuery(
            'SELECT r.reference, r.seats, r.unit_price, r.created_at, r.status,
                    t.id AS trip_id, t.origin, t.destination, t.departure_at
             FROM reservations r
             JOIN trips t ON t.id = r.trip_id
             WHERE r.user_id = ? AND r.deleted_at IS NULL AND t.departure_at ' . $comparison . ' ?
             ORDER BY t.departure_at ' . ($history ? 'DESC' : 'ASC'),
            [$userId, date('Y-m-d H:i:s')]
        )->fetchAll(PDO::FETCH_ASSOC);

        $this->app->render($history ? 'historique' : 'mes-reservations', [
            'reservations' => $reservations,
            'notice' => $history ? null : $this->takeFlash(),
            'auth_role' => $this->session->get('auth_role'),
            'csrf_token' => CsrfToken::ensure($this->session),
        ]);
    }

    /**
     * @return array<string,mixed>|null
     */
    private function findTrip(int $tripId): ?array
    {
        $trip = $this->db->runQuery(
            'SELECT id, origin, destination, departure_at, arrival_at, operator_name,
                    vehicle_name, price, capacity, seats_available
             FROM trips
             WHERE id = ? AND deleted_at IS NULL',
            [$tripId]
        )->fetch(PDO::FETCH_ASSOC);

        return is_array($trip) ? $trip : null;
    }

    /**
     * @param array<string,mixed> $trip
     */
    private function renderBooking(array $trip, string $error, string $requestToken): void
    {
        $this->app->render('reservation', [
            'trajet' => $trip,
            'csrf_token' => CsrfToken::ensure($this->session),
            'request_token' => preg_match('/^[a-f0-9]{64}$/', $requestToken) === 1
                ? $requestToken
                : bin2hex(random_bytes(32)),
            'error' => $error,
            'seats' => $this->postValue('seats'),
            'auth_role' => $this->session->get('auth_role'),
        ]);
    }

    private function currentUserId(): ?int
    {
        $userId = $this->session->get('auth_user_id');
        if (!is_int($userId) && !is_string($userId)) {
            return null;
        }

        $id = filter_var((string) $userId, FILTER_VALIDATE_INT);
        return is_int($id) && $id > 0 ? $id : null;
    }

    /**
     * @param mixed $id
     */
    private function normalizeId($id): ?int
    {
        if (!is_string($id) && !is_int($id)) {
            return null;
        }

        $value = filter_var((string) $id, FILTER_VALIDATE_INT);
        return is_int($value) && $value > 0 ? $value : null;
    }

    private function hasValidCsrfToken(): bool
    {
        return CsrfToken::isValid($this->session, $this->postValue('csrf_token'));
    }

    private function postValue(string $key): string
    {
        $data = $this->app->request()->data->getData();
        $value = $data[$key] ?? '';
        return is_string($value) ? trim($value) : '';
    }

    private function takeFlash(): ?string
    {
        $message = $this->session->get('reservation_notice');
        $this->session->delete('reservation_notice');
        return is_string($message) ? $message : null;
    }

    private function isUniqueViolation(PDOException $exception): bool
    {
        $errorInfo = $exception->errorInfo;
        if (is_array($errorInfo) && isset($errorInfo[1])) {
            $code = (int) $errorInfo[1];
            if ($code === 1062 || $code === 19) {
                return true;
            }
        }

        return strpos($exception->getMessage(), 'UNIQUE constraint failed') !== false;
    }
}
