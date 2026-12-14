<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use PDO;
use PDOException;

class CustomerController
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
        $search = trim($this->queryValue('q'));
        $pattern = '%' . $search . '%';

        try {
            $customers = $this->db->runQuery(
                'SELECT id, first_name, last_name, email, created_at
                 FROM users
                 WHERE role IN (\'client\', \'user\')
                   AND deleted_at IS NULL
                   AND (first_name LIKE ? OR last_name LIKE ? OR email LIKE ?)
                 ORDER BY last_name COLLATE NOCASE, first_name COLLATE NOCASE, id',
                [$pattern, $pattern, $pattern]
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $exception) {
            $this->logDatabaseError('list', $exception);
            $this->app->halt(500, 'Impossible de charger la liste des clients.');
            return;
        }

        $this->app->render('customers/index', [
            'customers' => $customers,
            'search' => $search,
            'csrf_token' => $this->ensureCsrfToken(),
            'notice' => $this->takeFlash(),
            'error' => $this->takeFlash('customer_flash_error'),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function show($id): void
    {
        try {
            $customer = $this->findCustomer($id);
        } catch (PDOException $exception) {
            $this->logDatabaseError('details', $exception);
            $this->app->halt(500, 'Impossible de charger les détails du client.');
            return;
        }

        if (!is_array($customer)) {
            $this->app->halt(404, 'Client introuvable.');
            return;
        }

        $this->app->render('customers/show', [
            'customer' => $customer,
            'notice' => $this->takeFlash(),
            'error' => $this->takeFlash('customer_flash_error'),
            'csrf_token' => $this->ensureCsrfToken(),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function editForm($id): void
    {
        try {
            $customer = $this->findCustomer($id);
        } catch (PDOException $exception) {
            $this->logDatabaseError('edit form', $exception);
            $this->app->halt(500, 'Impossible de charger ce client.');
            return;
        }

        if (!is_array($customer)) {
            $this->app->halt(404, 'Client introuvable.');
            return;
        }

        $this->renderEditForm($customer, null);
    }

    /**
     * @param string|int $id
     */
    public function update($id): void
    {
        try {
            $existingCustomer = $this->findCustomer($id);
        } catch (PDOException $exception) {
            $this->logDatabaseError('update lookup', $exception);
            $this->app->halt(500, 'Impossible de charger ce client.');
            return;
        }

        if (!is_array($existingCustomer)) {
            $this->app->halt(404, 'Client introuvable.');
            return;
        }

        $customer = array_merge(
            ['id' => $existingCustomer['id']],
            $this->postedCustomerData(),
            [
                'created_at' => $existingCustomer['created_at'],
                'updated_at' => $existingCustomer['updated_at'],
                'is_active' => $existingCustomer['is_active'],
            ]
        );

        if (!$this->hasValidCsrfToken()) {
            $this->renderEditForm($customer, 'Votre session a expiré. Veuillez réessayer.');
            return;
        }

        $error = $this->validateCustomerData($customer);
        if ($error !== null) {
            $this->renderEditForm($customer, $error);
            return;
        }

        $customerId = (int) $existingCustomer['id'];
        try {
            $this->db->beginTransaction();

            $duplicate = $this->db->runQuery(
                'SELECT id FROM users WHERE email = ? AND id <> ?',
                [$customer['email'], $customerId]
            )->fetch(PDO::FETCH_ASSOC);

            if (is_array($duplicate)) {
                $this->db->rollBack();
                $this->renderEditForm($customer, 'Un compte existe déjà avec cette adresse e-mail.');
                return;
            }

            if ($customer['email'] !== $existingCustomer['email']) {
                $this->db->runQuery(
                    'DELETE FROM password_reset_tokens WHERE email = ?',
                    [$existingCustomer['email']]
                );
            }

            $statement = $this->db->runQuery(
                'UPDATE users
                 SET first_name = ?, last_name = ?, email = ?, updated_at = ?
                 WHERE id = ? AND role IN (\'client\', \'user\') AND deleted_at IS NULL',
                [
                    $customer['first_name'],
                    $customer['last_name'],
                    $customer['email'],
                    gmdate('Y-m-d H:i:s'),
                    $customerId,
                ]
            );

            if ($statement->rowCount() !== 1) {
                $this->db->rollBack();
                $this->app->halt(404, 'Client introuvable.');
                return;
            }

            $this->db->commit();
        } catch (PDOException $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->logDatabaseError('update', $exception);
            $this->renderEditForm($customer, 'Impossible de modifier ce client pour le moment.');
            return;
        }

        $this->session->set('customer_flash', 'Les informations du client ont été modifiées.');
        $this->app->redirect($this->config->baseUrl() . 'customers/' . $customerId);
    }

    /**
     * @param string|int $id
     */
    public function delete($id): void
    {
        if (!$this->hasValidCsrfToken()) {
            $this->app->halt(403, 'Votre session a expiré. Veuillez actualiser la page.');
            return;
        }

        $customerId = $this->normalizeId($id);
        if ($customerId === null) {
            $this->app->halt(404, 'Client introuvable.');
            return;
        }

        try {
            $this->db->beginTransaction();
            $this->db->runQuery(
                'DELETE FROM password_reset_tokens
                 WHERE email = (SELECT email FROM users WHERE id = ?)',
                [$customerId]
            );
            $statement = $this->db->runQuery(
                'UPDATE users SET deleted_at = ?
                 WHERE id = ? AND role IN (\'client\', \'user\') AND deleted_at IS NULL',
                [gmdate('Y-m-d H:i:s'), $customerId]
            );
            if ($statement->rowCount() !== 1) {
                $this->db->rollBack();
                $this->app->halt(404, 'Client introuvable.');
                return;
            }
            $this->db->commit();
        } catch (PDOException $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->logDatabaseError('delete', $exception);
            $this->session->set(
                'customer_flash_error',
                'Ce client ne peut pas être supprimé pour le moment.'
            );
            $this->app->redirect($this->config->baseUrl() . 'customers');
            return;
        }

        $this->session->set('customer_flash', 'Le client a été supprimé.');
        $this->app->redirect($this->config->baseUrl() . 'customers');
    }

    /**
     * @param mixed $id
     * @return array<string,mixed>|null
     */
    private function findCustomer($id): ?array
    {
        $customerId = $this->normalizeId($id);
        if ($customerId === null) {
            return null;
        }

        $customer = $this->db->runQuery(
            'SELECT id, first_name, last_name, email, created_at, updated_at, role, is_active
             FROM users
             WHERE id = ? AND role IN (\'client\', \'user\') AND deleted_at IS NULL',
            [$customerId]
        )->fetch(PDO::FETCH_ASSOC);

        return is_array($customer) ? $customer : null;
    }

    /**
     * @return array{first_name:string,last_name:string,email:string}
     */
    private function postedCustomerData(): array
    {
        return [
            'first_name' => trim($this->postValue('first_name')),
            'last_name' => trim($this->postValue('last_name')),
            'email' => strtolower(trim($this->postValue('email'))),
        ];
    }

    /**
     * @param array<string,mixed> $customer
     */
    private function validateCustomerData(array $customer): ?string
    {
        $firstName = (string) ($customer['first_name'] ?? '');
        $lastName = (string) ($customer['last_name'] ?? '');
        $email = (string) ($customer['email'] ?? '');

        if ($firstName === '' || $lastName === '' || $email === '') {
            return 'Le prénom, le nom et l’adresse e-mail sont obligatoires.';
        }

        if ($this->characterLength($firstName) > 255 || $this->characterLength($lastName) > 255) {
            return 'Le prénom et le nom ne doivent pas dépasser 255 caractères.';
        }

        if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return 'Veuillez saisir une adresse e-mail valide.';
        }

        return null;
    }

    private function characterLength(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }

    /**
     * @param array<string,mixed> $customer
     */
    private function renderEditForm(array $customer, ?string $error): void
    {
        $this->app->render('customers/form', [
            'customer' => $customer,
            'error' => $error,
            'csrf_token' => $this->ensureCsrfToken(),
        ]);
    }

    private function postValue(string $key): string
    {
        $data = $this->app->request()->data->getData();
        $value = $data[$key] ?? '';
        return is_string($value) ? $value : '';
    }

    private function hasValidCsrfToken(): bool
    {
        $expected = $this->session->get('csrf_token');
        $submitted = $this->postValue('csrf_token');

        return is_string($expected)
            && $expected !== ''
            && $submitted !== ''
            && hash_equals($expected, $submitted);
    }

    /**
     * @param mixed $id
     */
    private function normalizeId($id): ?int
    {
        if (!is_int($id) && !is_string($id)) {
            return null;
        }

        if (preg_match('/^[1-9][0-9]*$/', (string) $id) !== 1) {
            return null;
        }

        $customerId = filter_var($id, FILTER_VALIDATE_INT);
        return is_int($customerId) ? $customerId : null;
    }

    private function queryValue(string $key): string
    {
        $query = $this->app->request()->query->getData();
        $value = $query[$key] ?? '';
        return is_string($value) ? $value : '';
    }

    private function ensureCsrfToken(): string
    {
        $token = $this->session->get('csrf_token');
        if (!is_string($token) || strlen($token) !== 64) {
            $token = bin2hex(random_bytes(32));
            $this->session->set('csrf_token', $token);
        }

        return $token;
    }

    private function takeFlash(string $key = 'customer_flash'): ?string
    {
        $message = $this->session->get($key);
        $this->session->delete($key);
        return is_string($message) ? $message : null;
    }

    private function logDatabaseError(string $operation, PDOException $exception): void
    {
        error_log('Customer ' . $operation . ' failed: ' . $exception->getMessage());
    }
}
