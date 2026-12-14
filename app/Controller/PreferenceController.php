<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Config;
use App\Utils\CsrfToken;
use App\Utils\Translator;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use PDO;
use PDOException;

class PreferenceController
{
    /** @var Engine */
    private $app;

    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /** @var Config */
    private $config;

    /** @var Translator */
    private $translator;

    public function __construct(
        Engine $app,
        SimplePdo $db,
        Session $session,
        Config $config,
        Translator $translator
    ) {
        $this->app = $app;
        $this->db = $db;
        $this->session = $session;
        $this->config = $config;
        $this->translator = $translator;
    }

    public function show(): void
    {
        $userId = $this->currentUserId();
        if ($userId === null) {
            $this->app->redirect($this->config->baseUrl() . 'login');
            return;
        }

        $this->renderForm($this->findPreferences($userId), null, $this->takeFlash());
    }

    public function update(): void
    {
        $userId = $this->currentUserId();
        if ($userId === null) {
            $this->app->redirect($this->config->baseUrl() . 'login');
            return;
        }

        $preferences = [
            'language' => $this->postValue('language'),
            'notifications_enabled' => $this->postValue('notifications_enabled') === '1' ? 1 : 0,
        ];

        if (!CsrfToken::isValid($this->session, $this->postValue('csrf_token'))) {
            $this->renderForm(
                $this->findPreferences($userId),
                $this->translator->translate('preferences.error_csrf'),
                null
            );
            return;
        }

        $language = $preferences['language'];
        $notificationValue = $this->postValue('notifications_enabled');
        if (
            !in_array($language, ['fr', 'mg'], true)
            || !in_array($notificationValue, ['', '0', '1'], true)
        ) {
            $this->renderForm($preferences, $this->translator->translate('preferences.error_invalid'), null);
            return;
        }

        try {
            if ($this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $this->db->runQuery(
                    'INSERT INTO user_preferences (user_id, language, notifications_enabled)
                     VALUES (?, ?, ?)
                     ON CONFLICT(user_id) DO UPDATE SET
                        language = excluded.language,
                        notifications_enabled = excluded.notifications_enabled',
                    [$userId, $language, $preferences['notifications_enabled']]
                );
            } else {
                $this->db->runQuery(
                    'INSERT INTO user_preferences (user_id, language, notifications_enabled)
                     VALUES (?, ?, ?)
                     ON DUPLICATE KEY UPDATE language = ?, notifications_enabled = ?',
                    [
                        $userId,
                        $language,
                        $preferences['notifications_enabled'],
                        $language,
                        $preferences['notifications_enabled'],
                    ]
                );
            }
        } catch (PDOException $exception) {
            error_log('Preference update failed: ' . $exception->getMessage());
            $this->renderForm($preferences, $this->translator->translate('preferences.error_save'), null);
            return;
        }

        $this->translator->setLanguage($language);
        $this->session->set('preferences_notice', $this->translator->translate('preferences.saved'));
        $this->app->redirect($this->config->baseUrl() . 'preferences');
    }

    /**
     * @return array{language:string,notifications_enabled:int}
     */
    private function findPreferences(int $userId): array
    {
        $preferences = $this->db->runQuery(
            'SELECT language, notifications_enabled FROM user_preferences WHERE user_id = ?',
            [$userId]
        )->fetch(PDO::FETCH_ASSOC);

        if (!is_array($preferences)) {
            return ['language' => 'fr', 'notifications_enabled' => 1];
        }

        return [
            'language' => (string) $preferences['language'],
            'notifications_enabled' => (int) $preferences['notifications_enabled'],
        ];
    }

    /**
     * @param array{language:string,notifications_enabled:int} $preferences
     */
    private function renderForm(array $preferences, ?string $error, ?string $notice): void
    {
        $this->app->render('preferences', [
            'preferences' => $preferences,
            'csrf_token' => CsrfToken::ensure($this->session),
            'error' => $error,
            'notice' => $notice,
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

    private function postValue(string $key): string
    {
        $data = $this->app->request()->data->getData();
        $value = $data[$key] ?? '';
        return is_string($value) ? trim($value) : '';
    }

    private function takeFlash(): ?string
    {
        $notice = $this->session->get('preferences_notice');
        $this->session->delete('preferences_notice');
        return is_string($notice) ? $notice : null;
    }
}
