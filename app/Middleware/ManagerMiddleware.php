<?php

declare(strict_types=1);

namespace App\Middleware;

class ManagerMiddleware extends AuthenticatedUserMiddleware
{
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
        if ($role !== 'manager') {
            $this->app->halt(403, 'Cette action est réservée au gestionnaire.');
        }
    }
}
