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

class AdminTripController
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

    public function index(): void
    {
        $trips = $this->db->runQuery(
            'SELECT t.id, t.origin, t.destination, t.departure_at, t.arrival_at,
                    t.operator_name, t.vehicle_name, t.price, t.capacity, t.seats_available,
                    COALESCE(SUM(r.seats), 0) AS reserved_seats
             FROM trips t
             LEFT JOIN reservations r ON r.trip_id = t.id AND r.deleted_at IS NULL
             WHERE t.deleted_at IS NULL
             GROUP BY t.id
             ORDER BY t.departure_at DESC'
        )->fetchAll(PDO::FETCH_ASSOC);

        $this->app->render('admin/trips/index', [
            'trips' => $trips,
            'csrf_token' => CsrfToken::ensure($this->session),
            'notice' => $this->takeFlash('admin_trip_notice'),
            'error' => $this->takeFlash('admin_trip_error'),
        ]);
    }

    public function createPage(): void
    {
        $this->renderForm('create', $this->emptyTrip(), null);
    }

    public function create(): void
    {
        $trip = $this->postedTrip();
        if (!CsrfToken::isValid($this->session, $this->postValue('csrf_token'))) {
            $this->renderForm('create', $trip, 'Votre session a expiré. Veuillez réessayer.');
            return;
        }

        $error = $this->validateTrip($trip);
        if ($error !== null) {
            $this->renderForm('create', $trip, $error);
            return;
        }

        $userId = $this->currentUserId();
        if ($userId === null) {
            $this->app->redirect($this->config->baseUrl() . 'login');
            return;
        }

        try {
            $this->db->runQuery(
                'INSERT INTO trips (
                    origin, destination, departure_at, arrival_at, operator_name,
                    vehicle_name, price, capacity, seats_available, created_by, created_at, updated_at
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $trip['origin'],
                    $trip['destination'],
                    $trip['departure_at'],
                    $trip['arrival_at'] !== '' ? $trip['arrival_at'] : null,
                    $trip['operator_name'],
                    $trip['vehicle_name'],
                    $trip['price'],
                    $trip['capacity'],
                    $trip['capacity'],
                    $userId,
                    date('Y-m-d H:i:s'),
                    date('Y-m-d H:i:s'),
                ]
            );
        } catch (PDOException $exception) {
            error_log('Trip creation failed: ' . $exception->getMessage());
            $this->renderForm('create', $trip, 'Impossible d’enregistrer le trajet pour le moment.');
            return;
        }

        $this->session->set('admin_trip_notice', 'Le trajet a été créé.');
        $this->app->redirect($this->config->baseUrl() . 'admin/trajets');
    }

    /**
     * @param string|int $id
     */
    public function editPage($id): void
    {
        $trip = $this->findTrip($id);
        if ($trip === null) {
            $this->app->halt(404, 'Trajet introuvable.');
            return;
        }

        $this->renderForm('edit', $this->tripForForm($trip), null, (int) $trip['id']);
    }

    /**
     * @param string|int $id
     */
    public function update($id): void
    {
        $tripId = $this->normalizeId($id);
        if ($tripId === null) {
            $this->app->halt(404, 'Trajet introuvable.');
            return;
        }

        $existing = $this->findTrip($tripId);
        if ($existing === null) {
            $this->app->halt(404, 'Trajet introuvable.');
            return;
        }

        $trip = $this->postedTrip();
        if (!CsrfToken::isValid($this->session, $this->postValue('csrf_token'))) {
            $this->renderForm('edit', $trip, 'Votre session a expiré. Veuillez réessayer.', $tripId);
            return;
        }

        $error = $this->validateTrip($trip);
        if ($error !== null) {
            $this->renderForm('edit', $trip, $error, $tripId);
            return;
        }

        try {
            $this->db->beginTransaction();
            $lockQuery = 'SELECT id FROM trips WHERE id = ?';
            if ($this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $lockQuery .= ' FOR UPDATE';
            }
            $lockedTrip = $this->db->runQuery($lockQuery, [$tripId])->fetch(PDO::FETCH_ASSOC);
            if (!is_array($lockedTrip)) {
                $this->db->rollBack();
                $this->app->halt(404, 'Trajet introuvable.');
                return;
            }

            $reservedSeats = (int) $this->db->runQuery(
                'SELECT COALESCE(SUM(seats), 0) FROM reservations
                 WHERE trip_id = ? AND deleted_at IS NULL',
                [$tripId]
            )->fetchColumn();
            if ((int) $trip['capacity'] < $reservedSeats) {
                $this->db->rollBack();
                $this->renderForm(
                    'edit',
                    $trip,
                    'La capacité ne peut pas être inférieure aux places déjà réservées.',
                    $tripId
                );
                return;
            }

            $this->db->runQuery(
                'UPDATE trips
                 SET origin = ?, destination = ?, departure_at = ?, arrival_at = ?,
                     operator_name = ?, vehicle_name = ?, price = ?, capacity = ?,
                     seats_available = ?, updated_at = ?
                 WHERE id = ?',
                [
                    $trip['origin'],
                    $trip['destination'],
                    $trip['departure_at'],
                    $trip['arrival_at'] !== '' ? $trip['arrival_at'] : null,
                    $trip['operator_name'],
                    $trip['vehicle_name'],
                    $trip['price'],
                    $trip['capacity'],
                    (int) $trip['capacity'] - $reservedSeats,
                    date('Y-m-d H:i:s'),
                    $tripId,
                ]
            );
            $this->db->commit();
        } catch (PDOException $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Trip update failed: ' . $exception->getMessage());
            $this->renderForm('edit', $trip, 'Impossible de modifier le trajet pour le moment.', $tripId);
            return;
        }

        $this->session->set('admin_trip_notice', 'Le trajet a été modifié.');
        $this->app->redirect($this->config->baseUrl() . 'admin/trajets');
    }

    /**
     * @param string|int $id
     */
    public function delete($id): void
    {
        if (!CsrfToken::isValid($this->session, $this->postValue('csrf_token'))) {
            $this->session->set('admin_trip_error', 'Votre session a expiré. Veuillez réessayer.');
            $this->app->redirect($this->config->baseUrl() . 'admin/trajets');
            return;
        }

        $tripId = $this->normalizeId($id);
        if ($tripId === null) {
            $this->app->halt(404, 'Trajet introuvable.');
            return;
        }

        try {
            $statement = $this->db->runQuery(
                'UPDATE trips SET deleted_at = ? WHERE id = ? AND deleted_at IS NULL',
                [date('Y-m-d H:i:s'), $tripId]
            );
        } catch (PDOException $exception) {
            if (!$this->isForeignKeyViolation($exception)) {
                error_log('Trip deletion failed: ' . $exception->getMessage());
                $this->session->set('admin_trip_error', 'Impossible de supprimer le trajet pour le moment.');
                $this->app->redirect($this->config->baseUrl() . 'admin/trajets');
                return;
            }

            $this->session->set(
                'admin_trip_error',
                'Ce trajet ne peut pas être supprimé car il possède déjà des réservations.'
            );
            $this->app->redirect($this->config->baseUrl() . 'admin/trajets');
            return;
        }

        if ($statement->rowCount() !== 1) {
            $this->app->halt(404, 'Trajet introuvable.');
            return;
        }

        $this->session->set('admin_trip_notice', 'Le trajet a été supprimé.');
        $this->app->redirect($this->config->baseUrl() . 'admin/trajets');
    }

    /**
     * @param array<string,mixed> $trip
     * @return array<string,string>
     */
    private function tripForForm(array $trip): array
    {
        return [
            'origin' => (string) $trip['origin'],
            'destination' => (string) $trip['destination'],
            'departure_at' => str_replace(' ', 'T', substr((string) $trip['departure_at'], 0, 16)),
            'arrival_at' => $trip['arrival_at'] === null
                ? ''
                : str_replace(' ', 'T', substr((string) $trip['arrival_at'], 0, 16)),
            'operator_name' => (string) $trip['operator_name'],
            'vehicle_name' => (string) $trip['vehicle_name'],
            'price' => (string) $trip['price'],
            'capacity' => (string) $trip['capacity'],
        ];
    }

    /**
     * @param array<string,string> $trip
     */
    private function renderForm(string $mode, array $trip, ?string $error, ?int $id = null): void
    {
        foreach (['departure_at', 'arrival_at'] as $dateField) {
            if (strpos($trip[$dateField], ' ') !== false) {
                $trip[$dateField] = str_replace(' ', 'T', substr($trip[$dateField], 0, 16));
            }
        }

        $action = $mode === 'create'
            ? $this->config->baseUrl() . 'admin/trajets'
            : $this->config->baseUrl() . 'admin/trajets/' . $id . '/edit';

        $this->app->render('admin/trips/form', [
            'mode' => $mode,
            'trip' => $trip,
            'error' => $error,
            'action' => $action,
            'csrf_token' => CsrfToken::ensure($this->session),
        ]);
    }

    /**
     * @return array<string,string>
     */
    private function emptyTrip(): array
    {
        return [
            'origin' => '',
            'destination' => '',
            'departure_at' => '',
            'arrival_at' => '',
            'operator_name' => '',
            'vehicle_name' => '',
            'price' => '',
            'capacity' => '',
        ];
    }

    /**
     * @return array<string,string>
     */
    private function postedTrip(): array
    {
        return [
            'origin' => trim($this->postValue('origin')),
            'destination' => trim($this->postValue('destination')),
            'departure_at' => trim($this->postValue('departure_at')),
            'arrival_at' => trim($this->postValue('arrival_at')),
            'operator_name' => trim($this->postValue('operator_name')),
            'vehicle_name' => trim($this->postValue('vehicle_name')),
            'price' => trim($this->postValue('price')),
            'capacity' => trim($this->postValue('capacity')),
        ];
    }

    /**
     * @param array<string,string> $trip
     */
    private function validateTrip(array &$trip): ?string
    {
        foreach (['origin', 'destination', 'departure_at', 'operator_name', 'vehicle_name', 'price', 'capacity'] as $field) {
            if ($trip[$field] === '') {
                return 'Veuillez remplir tous les champs obligatoires.';
            }
        }

        if (strlen($trip['origin']) > 150 || strlen($trip['destination']) > 150) {
            return 'Les villes ne doivent pas dépasser 150 caractères.';
        }

        if (strtolower($trip['origin']) === strtolower($trip['destination'])) {
            return 'La ville de départ doit être différente de la destination.';
        }

        if (strlen($trip['operator_name']) > 255 || strlen($trip['vehicle_name']) > 255) {
            return 'Le transporteur et le véhicule ne doivent pas dépasser 255 caractères.';
        }

        $departure = $this->parseDateTime($trip['departure_at']);
        if ($departure === null || $departure->format('Y-m-d H:i:s') < date('Y-m-d H:i:s')) {
            return 'Veuillez choisir une date et une heure de départ futures.';
        }
        $trip['departure_at'] = $departure->format('Y-m-d H:i:s');

        if ($trip['arrival_at'] !== '') {
            $arrival = $this->parseDateTime($trip['arrival_at']);
            if ($arrival === null || $arrival <= $departure) {
                return 'L’arrivée doit être postérieure au départ.';
            }
            $trip['arrival_at'] = $arrival->format('Y-m-d H:i:s');
        }

        $price = filter_var($trip['price'], FILTER_VALIDATE_INT);
        $capacity = filter_var($trip['capacity'], FILTER_VALIDATE_INT);
        if (!is_int($price) || $price < 1 || !is_int($capacity) || $capacity < 1) {
            return 'Le tarif et la capacité doivent être des nombres entiers positifs.';
        }

        $trip['price'] = (string) $price;
        $trip['capacity'] = (string) $capacity;

        return null;
    }

    private function parseDateTime(string $value): ?\DateTimeImmutable
    {
        $dateTime = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $value);
        $errors = \DateTimeImmutable::getLastErrors();
        if (
            $dateTime === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $dateTime->format('Y-m-d\TH:i') !== $value
        ) {
            return null;
        }

        return $dateTime;
    }

    /**
     * @param string|int $id
     * @return array<string,mixed>|null
     */
    private function findTrip($id): ?array
    {
        $tripId = $this->normalizeId($id);
        if ($tripId === null) {
            return null;
        }

        $trip = $this->db->runQuery(
            'SELECT id, origin, destination, departure_at, arrival_at, operator_name,
                    vehicle_name, price, capacity, seats_available
             FROM trips WHERE id = ? AND deleted_at IS NULL',
            [$tripId]
        )->fetch(PDO::FETCH_ASSOC);

        return is_array($trip) ? $trip : null;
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

    private function currentUserId(): ?int
    {
        $userId = $this->session->get('auth_user_id');
        if (!is_int($userId) && !is_string($userId)) {
            return null;
        }

        $id = filter_var((string) $userId, FILTER_VALIDATE_INT);
        return is_int($id) && $id > 0 ? $id : null;
    }

    private function postValue(string $key): string
    {
        $data = $this->app->request()->data->getData();
        $value = $data[$key] ?? '';
        return is_string($value) ? $value : '';
    }

    private function takeFlash(string $key): ?string
    {
        $message = $this->session->get($key);
        $this->session->delete($key);
        return is_string($message) ? $message : null;
    }

    private function isForeignKeyViolation(PDOException $exception): bool
    {
        $errorInfo = $exception->errorInfo;
        if (is_array($errorInfo) && isset($errorInfo[1]) && (int) $errorInfo[1] === 1451) {
            return true;
        }

        return strpos($exception->getMessage(), 'FOREIGN KEY constraint failed') !== false;
    }
}
