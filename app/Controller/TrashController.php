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

class TrashController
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
        $role = $this->session->get('auth_role');
        if (!in_array($role, ['admin', 'manager'], true)) {
            $this->app->halt(403, 'Accès réservé à l’administration.');
            return;
        }

        $items = [];

        if ($role === 'admin') {
            foreach ($this->db->runQuery(
                'SELECT id, reference AS label, deleted_at
                 FROM reservations WHERE deleted_at IS NOT NULL'
            )->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $items[] = $this->item('reservation', 'Réservation', $row);
            }

            foreach ($this->db->runQuery(
                'SELECT id, origin, destination, deleted_at
                 FROM trips WHERE deleted_at IS NOT NULL'
            )->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $row['label'] = $row['origin'] . ' → ' . $row['destination'];
                $items[] = $this->item('trip', 'Trajet', $row);
            }

            foreach ($this->db->runQuery(
                'SELECT id, first_name, last_name, email, deleted_at
                 FROM users
                 WHERE deleted_at IS NOT NULL AND role IN (\'client\', \'user\')'
            )->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $row['label'] = trim($row['first_name'] . ' ' . $row['last_name']) . ' (' . $row['email'] . ')';
                $items[] = $this->item('customer', 'Client', $row);
            }
        }

        foreach ($this->db->runQuery(
            'SELECT id, name AS label, deleted_at
             FROM categories WHERE deleted_at IS NOT NULL'
        )->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $items[] = $this->item('category', 'Catégorie', $row);
        }

        usort($items, static function (array $left, array $right): int {
            return strcmp((string) $right['deleted_at'], (string) $left['deleted_at']);
        });

        $auditLog = [];
        if ($role === 'admin') {
            $auditLog = $this->db->runQuery(
                'SELECT action, item_type, item_id, item_label, actor_email, created_at
                 FROM trash_audit_log
                 ORDER BY id DESC
                 LIMIT 100'
            )->fetchAll(PDO::FETCH_ASSOC);
        }

        $this->app->render('admin/trash/index', [
            'items' => $items,
            'audit_log' => $auditLog,
            'auth_role' => $role,
            'csrf_token' => CsrfToken::ensure($this->session),
            'return_url' => $role === 'manager'
                ? $this->config->baseUrl() . 'categories'
                : $this->config->baseUrl() . 'admin/trajets',
            'notice' => $this->takeFlash('trash_notice'),
            'error' => $this->takeFlash('trash_error'),
        ]);
    }

    /**
     * @param mixed $type
     * @param string|int $id
     */
    public function restore($type, $id): void
    {
        $role = $this->session->get('auth_role');
        if (!in_array($role, ['admin', 'manager'], true)) {
            $this->app->halt(403, 'Accès réservé à l’administration.');
            return;
        }

        if (!CsrfToken::isValid($this->session, $this->postValue('csrf_token'))) {
            $this->session->set('trash_error', 'Votre session a expiré. Veuillez réessayer.');
            $this->app->redirect($this->config->baseUrl() . 'admin/corbeille');
            return;
        }

        $itemId = $this->normalizeId($id);
        $allowedTypes = ['reservation', 'trip', 'customer', 'category'];
        if (!is_string($type) || !in_array($type, $allowedTypes, true) || $itemId === null) {
            $this->app->halt(404, 'Élément introuvable dans la corbeille.');
            return;
        }
        if ($role === 'manager' && $type !== 'category') {
            $this->app->halt(403, 'Vous ne pouvez restaurer que les catégories.');
            return;
        }

        try {
            $this->db->beginTransaction();
            $label = $this->restoreItem($type, $itemId);
            $this->writeAuditEntry('restore', $type, $itemId, $label);
            $this->db->commit();
        } catch (PDOException $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Trash restore failed: ' . $exception->getMessage());
            $this->session->set('trash_error', 'Impossible de restaurer cet élément pour le moment.');
            $this->app->redirect($this->config->baseUrl() . 'admin/corbeille');
            return;
        } catch (\RuntimeException $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->session->set('trash_error', $exception->getMessage());
            $this->app->redirect($this->config->baseUrl() . 'admin/corbeille');
            return;
        }

        $this->session->set('trash_notice', 'L’élément a été restauré.');
        $this->app->redirect($this->config->baseUrl() . 'admin/corbeille');
    }

    /**
     * @param mixed $type
     * @param string|int $id
     */
    public function permanentlyDelete($type, $id): void
    {
        if ($this->session->get('auth_role') !== 'admin') {
            $this->app->halt(403, 'La suppression définitive est réservée à l’administrateur.');
            return;
        }

        if (!CsrfToken::isValid($this->session, $this->postValue('csrf_token'))) {
            $this->session->set('trash_error', 'Votre session a expiré. Veuillez réessayer.');
            $this->app->redirect($this->config->baseUrl() . 'admin/corbeille');
            return;
        }

        $itemId = $this->normalizeId($id);
        $allowedTypes = ['reservation', 'trip', 'customer', 'category'];
        if (!is_string($type) || !in_array($type, $allowedTypes, true) || $itemId === null) {
            $this->app->halt(404, 'Élément introuvable dans la corbeille.');
            return;
        }

        try {
            $this->db->beginTransaction();
            $label = $this->findDeletedItemLabel($type, $itemId);
            if ($label === null) {
                $this->db->rollBack();
                $this->app->halt(404, 'Élément introuvable dans la corbeille.');
                return;
            }

            $this->assertNoLinkedRecords($type, $itemId);
            $tables = [
                'reservation' => 'reservations',
                'trip' => 'trips',
                'customer' => 'users',
                'category' => 'categories',
            ];
            $roleFilter = $type === 'customer' ? ' AND role IN (\'client\', \'user\')' : '';
            $statement = $this->db->runQuery(
                'DELETE FROM ' . $tables[$type] . ' WHERE id = ? AND deleted_at IS NOT NULL' . $roleFilter,
                [$itemId]
            );
            if ($statement->rowCount() !== 1) {
                throw new \RuntimeException('Élément introuvable dans la corbeille.');
            }

            $this->writeAuditEntry('permanent_delete', $type, $itemId, $label);
            $this->db->commit();
        } catch (PDOException $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Permanent trash deletion failed: ' . $exception->getMessage());
            $this->session->set('trash_error', 'Impossible de supprimer définitivement cet élément.');
            $this->app->redirect($this->config->baseUrl() . 'admin/corbeille');
            return;
        } catch (\RuntimeException $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->session->set('trash_error', $exception->getMessage());
            $this->app->redirect($this->config->baseUrl() . 'admin/corbeille');
            return;
        }

        $this->session->set('trash_notice', 'L’élément a été supprimé définitivement.');
        $this->app->redirect($this->config->baseUrl() . 'admin/corbeille');
    }

    /**
     * @param array<string,mixed> $row
     * @return array{type:string,kind:string,id:int,label:string,deleted_at:string}
     */
    private function item(string $kind, string $type, array $row): array
    {
        return [
            'type' => $type,
            'kind' => $kind,
            'id' => (int) $row['id'],
            'label' => (string) $row['label'],
            'deleted_at' => (string) $row['deleted_at'],
        ];
    }

    private function restoreItem(string $type, int $itemId): string
    {
        if ($type === 'reservation') {
            $query = 'SELECT r.seats, r.trip_id, r.reference, t.seats_available,
                             t.deleted_at AS trip_deleted_at, u.deleted_at AS customer_deleted_at
                      FROM reservations r
                      JOIN trips t ON t.id = r.trip_id
                      JOIN users u ON u.id = r.user_id
                      WHERE r.id = ? AND r.deleted_at IS NOT NULL';
        } else {
            $table = [
                'trip' => 'trips',
                'customer' => 'users',
                'category' => 'categories',
            ][$type];
            $columns = [
                'trip' => 'origin, destination',
                'customer' => 'first_name, last_name, email',
                'category' => 'name',
            ][$type];
            $roleFilter = $type === 'customer' ? ' AND role IN (\'client\', \'user\')' : '';
            $query = 'SELECT ' . $columns . ' FROM ' . $table
                . ' WHERE id = ? AND deleted_at IS NOT NULL' . $roleFilter;
        }

        if ($this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $query .= ' FOR UPDATE';
        }
        $item = $this->db->runQuery($query, [$itemId])->fetch(PDO::FETCH_ASSOC);
        if (!is_array($item)) {
            throw new \RuntimeException('Élément introuvable dans la corbeille.');
        }

        if ($type === 'reservation' && $item['trip_deleted_at'] !== null) {
            throw new \RuntimeException('Restaurez d’abord le trajet associé à cette réservation.');
        }

        if ($type === 'reservation' && $item['customer_deleted_at'] !== null) {
            throw new \RuntimeException('Restaurez d’abord le client associé à cette réservation.');
        }

        if ($type === 'reservation') {
            if ((int) $item['seats_available'] < (int) $item['seats']) {
                throw new \RuntimeException('Les places disponibles ne suffisent plus pour restaurer cette réservation.');
            }

            $updatedTrip = $this->db->runQuery(
                'UPDATE trips SET seats_available = seats_available - ?
                 WHERE id = ? AND deleted_at IS NULL AND seats_available >= ?',
                [
                    (int) $item['seats'],
                    (int) $item['trip_id'],
                    (int) $item['seats'],
                ]
            );
            if ($updatedTrip->rowCount() !== 1) {
                throw new \RuntimeException('Les places disponibles ont changé. Veuillez réessayer.');
            }

            $updatedReservation = $this->db->runQuery(
                'UPDATE reservations SET deleted_at = NULL
                 WHERE id = ? AND deleted_at IS NOT NULL',
                [$itemId]
            );
            if ($updatedReservation->rowCount() !== 1) {
                throw new \RuntimeException('Élément introuvable dans la corbeille.');
            }

            return (string) $item['reference'];
        }

        $table = [
            'trip' => 'trips',
            'customer' => 'users',
            'category' => 'categories',
        ][$type];
        $roleFilter = $type === 'customer' ? ' AND role IN (\'client\', \'user\')' : '';
        $updatedItem = $this->db->runQuery(
            'UPDATE ' . $table . ' SET deleted_at = NULL
             WHERE id = ? AND deleted_at IS NOT NULL' . $roleFilter,
            [$itemId]
        );
        if ($updatedItem->rowCount() !== 1) {
            throw new \RuntimeException('Élément introuvable dans la corbeille.');
        }

        if ($type === 'trip') {
            return (string) $item['origin'] . ' → ' . (string) $item['destination'];
        }
        if ($type === 'customer') {
            return trim((string) $item['first_name'] . ' ' . (string) $item['last_name'])
                . ' (' . (string) $item['email'] . ')';
        }

        return (string) $item['name'];
    }

    private function findDeletedItemLabel(string $type, int $itemId): ?string
    {
        $selects = [
            'reservation' => 'SELECT reference AS label FROM reservations',
            'trip' => 'SELECT origin, destination FROM trips',
            'customer' => 'SELECT first_name, last_name, email FROM users',
            'category' => 'SELECT name AS label FROM categories',
        ];
        $roleFilter = $type === 'customer' ? ' AND role IN (\'client\', \'user\')' : '';
        $query = $selects[$type] . ' WHERE id = ? AND deleted_at IS NOT NULL' . $roleFilter;
        if ($this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $query .= ' FOR UPDATE';
        }
        $item = $this->db->runQuery($query, [$itemId])->fetch(PDO::FETCH_ASSOC);
        if (!is_array($item)) {
            return null;
        }

        if ($type === 'trip') {
            return (string) $item['origin'] . ' → ' . (string) $item['destination'];
        }
        if ($type === 'customer') {
            return trim((string) $item['first_name'] . ' ' . (string) $item['last_name'])
                . ' (' . (string) $item['email'] . ')';
        }

        return (string) $item['label'];
    }

    private function assertNoLinkedRecords(string $type, int $itemId): void
    {
        $queries = [
            'trip' => [
                'SELECT COUNT(*) FROM reservations WHERE trip_id = ?',
                'Ce trajet est lié à des réservations. Supprimez-les d’abord définitivement.',
            ],
            'customer' => [
                'SELECT (SELECT COUNT(*) FROM reservations WHERE user_id = ?)
                      + (SELECT COUNT(*) FROM trips WHERE created_by = ?)',
                'Ce client est lié à des réservations ou des trajets. Supprimez d’abord ces éléments définitivement.',
            ],
            'category' => [
                'SELECT COUNT(*) FROM products WHERE category_id = ?',
                'Cette catégorie contient encore des produits et ne peut pas être supprimée définitivement.',
            ],
        ];
        if ($type === 'reservation') {
            return;
        }

        $query = $queries[$type];
        $parameters = $type === 'customer' ? [$itemId, $itemId] : [$itemId];
        if ((int) $this->db->runQuery($query[0], $parameters)->fetchColumn() > 0) {
            throw new \RuntimeException($query[1]);
        }
    }

    private function writeAuditEntry(string $action, string $type, int $itemId, string $label): void
    {
        $actorId = $this->normalizeId($this->session->get('auth_user_id'));
        $actorEmail = $this->session->get('auth_email');
        $this->db->runQuery(
            'INSERT INTO trash_audit_log (
                action, item_type, item_id, item_label, actor_user_id, actor_email, created_at
             ) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $action,
                $type,
                $itemId,
                $label,
                $actorId,
                is_string($actorEmail) ? $actorEmail : '',
                gmdate('Y-m-d H:i:s'),
            ]
        );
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
