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

class ProfileController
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

    public function show(): void
    {
        $profile = $this->findProfile();
        if ($profile === null) {
            $this->app->halt(404, 'Compte introuvable.');
            return;
        }

        $this->renderForm($profile, null, $this->takeFlash());
    }

    public function update(): void
    {
        $existing = $this->findProfile();
        if ($existing === null) {
            $this->app->halt(404, 'Compte introuvable.');
            return;
        }

        $profile = array_merge($existing, [
            'first_name' => trim($this->postValue('first_name')),
            'last_name' => trim($this->postValue('last_name')),
            'email' => strtolower(trim($this->postValue('email'))),
            'phone' => trim($this->postValue('phone')),
        ]);

        if (!CsrfToken::isValid($this->session, $this->postValue('csrf_token'))) {
            $this->renderForm($profile, 'Votre session a expiré. Veuillez réessayer.', null);
            return;
        }

        $error = $this->validate($profile);
        if ($error !== null) {
            $this->renderForm($profile, $error, null);
            return;
        }

        $userId = $this->currentUserId();
        if ($userId === null) {
            $this->app->redirect($this->config->baseUrl() . 'login');
            return;
        }

        try {
            $duplicate = $this->db->runQuery(
                'SELECT id FROM users WHERE email = ? AND id <> ?',
                [$profile['email'], $userId]
            )->fetch(PDO::FETCH_ASSOC);
            if (is_array($duplicate)) {
                $this->renderForm($profile, 'Un compte existe déjà avec cette adresse e-mail.', null);
                return;
            }

            $this->db->beginTransaction();
            if ($profile['email'] !== $existing['email']) {
                $this->db->runQuery(
                    'DELETE FROM password_reset_tokens WHERE email = ?',
                    [$existing['email']]
                );
            }

            $this->db->runQuery(
                'UPDATE users
                 SET first_name = ?, last_name = ?, email = ?, phone = ?, updated_at = ?
                 WHERE id = ? AND role <> \'admin\'',
                [
                    $profile['first_name'],
                    $profile['last_name'],
                    $profile['email'],
                    $profile['phone'],
                    date('Y-m-d H:i:s'),
                    $userId,
                ]
            );
            $this->db->commit();
        } catch (PDOException $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Profile update failed: ' . $exception->getMessage());
            $this->renderForm($profile, 'Impossible de modifier le profil pour le moment.', null);
            return;
        }

        $this->session->set('auth_email', $profile['email']);
        $this->session->set('profile_notice', 'Votre profil a été mis à jour.');
        $this->app->redirect($this->config->baseUrl() . 'profil');
    }

    /**
     * @return array<string,mixed>|null
     */
    private function findProfile(): ?array
    {
        $userId = $this->currentUserId();
        if ($userId === null) {
            return null;
        }

        $profile = $this->db->runQuery(
            'SELECT id, first_name, last_name, email, phone
             FROM users
             WHERE id = ? AND role <> \'admin\'',
            [$userId]
        )->fetch(PDO::FETCH_ASSOC);

        return is_array($profile) ? $profile : null;
    }

    /**
     * @param array<string,mixed> $profile
     */
    private function renderForm(array $profile, ?string $error, ?string $notice): void
    {
        $this->app->render('profil', [
            'profil' => $profile,
            'csrf_token' => CsrfToken::ensure($this->session),
            'error' => $error,
            'notice' => $notice,
            'auth_role' => $this->session->get('auth_role'),
        ]);
    }

    /**
     * @param array<string,mixed> $profile
     */
    private function validate(array $profile): ?string
    {
        $firstName = (string) $profile['first_name'];
        $lastName = (string) $profile['last_name'];
        $email = (string) $profile['email'];
        $phone = (string) $profile['phone'];

        if ($firstName === '' || $lastName === '' || $email === '') {
            return 'Le prénom, le nom et l’adresse e-mail sont obligatoires.';
        }

        if (strlen($firstName) > 255 || strlen($lastName) > 255) {
            return 'Le prénom et le nom ne doivent pas dépasser 255 caractères.';
        }

        if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return 'Veuillez saisir une adresse e-mail valide.';
        }

        if (strlen($phone) > 32) {
            return 'Le numéro de téléphone ne doit pas dépasser 32 caractères.';
        }

        return null;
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

    private function takeFlash(): ?string
    {
        $notice = $this->session->get('profile_notice');
        $this->session->delete('profile_notice');
        return is_string($notice) ? $notice : null;
    }
}
