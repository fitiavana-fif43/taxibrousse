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

class AdminPasswordResetController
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
        try {
            $requests = $this->db->runQuery(
                'SELECT r.id, r.email, r.requested_at, r.expires_at, r.attempts
                 FROM password_reset_requests r
                 JOIN users u ON u.email = r.email
                 WHERE r.used_at IS NULL AND u.role = \'client\' AND u.is_active = 1
                 ORDER BY r.requested_at DESC'
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $exception) {
            error_log('Unable to load password reset requests: ' . $exception->getMessage());
            $requests = [];
            $this->session->set('admin_password_reset_error', 'Impossible de charger les demandes pour le moment.');
        }

        $this->app->render('admin/password-reset-requests/index', [
            'requests' => $requests,
            'csrf_token' => CsrfToken::ensure($this->session),
            'notice' => $this->takeFlash('admin_password_reset_notice'),
            'error' => $this->takeFlash('admin_password_reset_error'),
            'generated_code' => $this->takeFlash('admin_password_reset_code'),
            'generated_email' => $this->takeFlash('admin_password_reset_email'),
        ]);
    }

    public function generateCode(): void
    {
        if (!CsrfToken::isValid($this->session, $this->postValue('csrf_token'))) {
            $this->setErrorAndRedirect('Votre session a expiré. Veuillez réessayer.');
            return;
        }

        $requestId = filter_var($this->postValue('request_id'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        $adminId = $this->currentUserId();
        if (!is_int($requestId) || $adminId === null) {
            $this->setErrorAndRedirect('Cette demande ne peut pas être traitée.');
            return;
        }

        $request = $this->db->runQuery(
            'SELECT r.id, r.email
             FROM password_reset_requests r
             JOIN users u ON u.email = r.email
             WHERE r.id = ? AND r.used_at IS NULL AND u.role = \'client\' AND u.is_active = 1',
            [$requestId]
        )->fetch(PDO::FETCH_ASSOC);
        if (!is_array($request)) {
            $this->setErrorAndRedirect('Cette demande est introuvable ou a déjà été traitée.');
            return;
        }

        $code = sprintf('%06d', random_int(0, 999999));
        $now = time();
        $expiresAt = gmdate('Y-m-d H:i:s', $now + 900);
        try {
            $updated = $this->db->runQuery(
                'UPDATE password_reset_requests
                 SET code_hash = ?, expires_at = ?, attempts = 0, issued_by = ?
                 WHERE id = ? AND used_at IS NULL',
                [password_hash($code, PASSWORD_DEFAULT), $expiresAt, $adminId, $requestId]
            );
        } catch (PDOException $exception) {
            error_log('Unable to issue client password reset code: ' . $exception->getMessage());
            $this->setErrorAndRedirect('Impossible de générer le code pour le moment.');
            return;
        }

        if ($updated->rowCount() !== 1) {
            $this->setErrorAndRedirect('Cette demande a déjà été traitée. Actualisez la page.');
            return;
        }

        $this->session->set('admin_password_reset_code', $code);
        $this->session->set('admin_password_reset_email', (string) $request['email']);
        $this->session->set('admin_password_reset_notice', 'Le code est prêt à être communiqué au client.');
        $this->redirectToDashboard();
    }

    private function currentUserId(): ?int
    {
        $userId = $this->session->get('auth_user_id');
        if (is_int($userId) && $userId > 0) {
            return $userId;
        }

        if (is_string($userId) && preg_match('/^[1-9][0-9]*$/', $userId) === 1) {
            return (int) $userId;
        }

        return null;
    }

    private function postValue(string $key): string
    {
        $data = $this->app->request()->data->getData();
        $value = $data[$key] ?? '';
        return is_string($value) ? trim($value) : '';
    }

    private function takeFlash(string $key): ?string
    {
        $message = $this->session->get($key);
        $this->session->delete($key);
        return is_string($message) ? $message : null;
    }

    private function setErrorAndRedirect(string $message): void
    {
        $this->session->set('admin_password_reset_error', $message);
        $this->redirectToDashboard();
    }

    private function redirectToDashboard(): void
    {
        $this->app->redirect($this->config->baseUrl() . 'admin/password-reset-requests');
    }
}
