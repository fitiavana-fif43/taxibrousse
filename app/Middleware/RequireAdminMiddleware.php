<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use PDO;
use PDOException;

class RequireAdminMiddleware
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
     * @param array<string,mixed> $params
     */
    public function before(array $params): bool
    {
        $userId = $this->session->get('auth_user_id');
        $authenticated = is_int($userId)
            || (is_string($userId) && ctype_digit($userId));

        if (!$authenticated || (int) $userId < 1) {
            $this->app->redirect($this->config->baseUrl() . 'login');
            return false;
        }

        try {
            $user = $this->db->runQuery(
                'SELECT role, is_active FROM users WHERE id = ? AND deleted_at IS NULL',
                [(int) $userId]
            )->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $exception) {
            error_log('Admin authorization lookup failed: ' . $exception->getMessage());
            $this->app->halt(500, 'Impossible de vérifier les droits d’accès.');
            return false;
        }

        if (!is_array($user) || $user['role'] !== 'admin' || (int) $user['is_active'] !== 1) {
            $this->app->halt(403, 'Accès réservé à l’administration.');
            return false;
        }

        return true;
    }
}
