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

class AdminReservationController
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
        $reservations = $this->db->runQuery(
            'SELECT r.id, r.reference, r.seats, r.unit_price, r.created_at, r.status,
                    u.first_name, u.last_name, u.email,
                    t.origin, t.destination, t.departure_at
             FROM reservations r
             JOIN users u ON u.id = r.user_id
             JOIN trips t ON t.id = r.trip_id
             WHERE u.role = ? AND r.deleted_at IS NULL
             ORDER BY r.created_at DESC, r.id DESC',
            ['client']
        )->fetchAll(PDO::FETCH_ASSOC);

        $this->app->render('admin/reservations/index', [
            'reservations' => $reservations,
            'reservation_count' => count($reservations),
            'csrf_token' => CsrfToken::ensure($this->session),
            'notice' => $this->takeFlash('admin_reservation_notice'),
            'error' => $this->takeFlash('admin_reservation_error'),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function confirm($id): void
    {
        if (!CsrfToken::isValid($this->session, $this->postValue('csrf_token'))) {
            $this->session->set('admin_reservation_error', 'Votre session a expiré. Veuillez réessayer.');
            $this->app->redirect($this->config->baseUrl() . 'admin/reservations');
            return;
        }

        $reservationId = $this->normalizeId($id);
        if ($reservationId === null) {
            $this->app->halt(404, 'Réservation introuvable.');
            return;
        }

        try {
            $statement = $this->db->runQuery(
                'UPDATE reservations
                 SET status = ?
                 WHERE id = ? AND status = ? AND deleted_at IS NULL',
                ['confirmed', $reservationId, 'pending']
            );
        } catch (PDOException $exception) {
            error_log('Reservation confirmation failed: ' . $exception->getMessage());
            $this->session->set(
                'admin_reservation_error',
                'Impossible de confirmer cette réservation pour le moment.'
            );
            $this->app->redirect($this->config->baseUrl() . 'admin/reservations');
            return;
        }

        if ($statement->rowCount() !== 1) {
            $this->session->set(
                'admin_reservation_error',
                'Cette réservation est introuvable, supprimée ou déjà confirmée.'
            );
            $this->app->redirect($this->config->baseUrl() . 'admin/reservations');
            return;
        }

        $this->session->set('admin_reservation_notice', 'La réservation a été confirmée.');
        $this->app->redirect($this->config->baseUrl() . 'admin/reservations');
    }

    /**
     * @param string|int $id
     */
    public function delete($id): void
    {
        if (!CsrfToken::isValid($this->session, $this->postValue('csrf_token'))) {
            $this->session->set('admin_reservation_error', 'Votre session a expiré. Veuillez réessayer.');
            $this->app->redirect($this->config->baseUrl() . 'admin/reservations');
            return;
        }

        $reservationId = $this->normalizeId($id);
        if ($reservationId === null) {
            $this->app->halt(404, 'Réservation introuvable.');
            return;
        }

        try {
            $this->db->beginTransaction();
            $query = 'SELECT r.seats, r.trip_id
                      FROM reservations r
                      WHERE r.id = ? AND r.deleted_at IS NULL';
            if ($this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $query .= ' FOR UPDATE';
            }
            $reservation = $this->db->runQuery($query, [$reservationId])->fetch(PDO::FETCH_ASSOC);
            if (!is_array($reservation)) {
                $this->db->rollBack();
                $this->app->halt(404, 'Réservation introuvable.');
                return;
            }

            $this->db->runQuery(
                'UPDATE trips
                 SET seats_available = CASE
                     WHEN seats_available + ? > capacity THEN capacity
                     ELSE seats_available + ?
                 END
                 WHERE id = ?',
                [
                    (int) $reservation['seats'],
                    (int) $reservation['seats'],
                    (int) $reservation['trip_id'],
                ]
            );
            $statement = $this->db->runQuery(
                'UPDATE reservations SET deleted_at = ? WHERE id = ? AND deleted_at IS NULL',
                [gmdate('Y-m-d H:i:s'), $reservationId]
            );
            if ($statement->rowCount() !== 1) {
                $this->db->rollBack();
                $this->app->halt(404, 'Réservation introuvable.');
                return;
            }

            $this->db->commit();
        } catch (PDOException $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Reservation deletion failed: ' . $exception->getMessage());
            $this->session->set(
                'admin_reservation_error',
                'Impossible de déplacer la réservation dans la corbeille pour le moment.'
            );
            $this->app->redirect($this->config->baseUrl() . 'admin/reservations');
            return;
        }

        $this->session->set('admin_reservation_notice', 'La réservation a été déplacée dans la corbeille.');
        $this->app->redirect($this->config->baseUrl() . 'admin/reservations');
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
}
