<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Utils\Translator;
use flight\database\SimplePdo;
use flight\Session;
use PDO;

class UserPreferenceMiddleware
{
    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /** @var Translator */
    private $translator;

    public function __construct(SimplePdo $db, Session $session, Translator $translator)
    {
        $this->db = $db;
        $this->session = $session;
        $this->translator = $translator;
    }

    /**
     * @param array<string,mixed> $params
     */
    public function before(array $params): void
    {
        $userId = $this->session->get('auth_user_id');
        if (!is_int($userId) && !is_string($userId)) {
            $this->translator->setLanguage('fr');
            return;
        }

        $id = filter_var((string) $userId, FILTER_VALIDATE_INT);
        if (!is_int($id) || $id < 1) {
            $this->translator->setLanguage('fr');
            return;
        }

        $preference = $this->db->runQuery(
            'SELECT language FROM user_preferences WHERE user_id = ?',
            [$id]
        )->fetch(PDO::FETCH_ASSOC);

        $this->translator->setLanguage(is_array($preference) ? (string) $preference['language'] : 'fr');
    }
}
