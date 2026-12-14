<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Utils\Config;
use App\Utils\CsrfToken;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use PDO;

class AuthenticatedUserMiddleware
{
    /** @var Engine */
    protected $app;

    /** @var SimplePdo */
    protected $db;

    /** @var Session */
    protected $session;

    /** @var Config */
    protected $config;

    public function __construct(Engine $app, SimplePdo $db, Session $session, Config $config)
    {
        $this->app = $app;
        $this->db = $db;
        $this->session = $session;
        $this->config = $config;
    }

    /**
     * @param array<string,mixed> $params
     */
    public function before(array $params): void
    {
        $role = $this->currentRole();
        if ($role === null) {
            $this->app->redirect($this->config->baseUrl() . 'login');
            return;
        }

        $this->session->set('auth_role', $role);
    }

    protected function currentRole(): ?string
    {
        $email = $this->session->get('auth_email');
        if (!is_string($email) || $email === '') {
            return null;
        }

        $user = $this->db->runQuery(
            'SELECT role, is_active FROM users WHERE email = ? AND deleted_at IS NULL',
            [$email]
        )->fetch(PDO::FETCH_ASSOC);

        if (!is_array($user) || !isset($user['role']) || (int) $user['is_active'] !== 1) {
            $this->invalidateSession();
            return null;
        }

        $role = (string) $user['role'];
        if (!in_array($role, ['client', 'user', 'manager', 'admin'], true)) {
            $this->invalidateSession();
            return null;
        }

        return $role;
    }

    private function invalidateSession(): void
    {
        $this->session->clear();
        $this->session->regenerate(true);
        CsrfToken::ensure($this->session);
    }
}
