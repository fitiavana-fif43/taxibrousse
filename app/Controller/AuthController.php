<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use PDO;
use RuntimeException;

class AuthController
{
    /** @var Engine */
    private $app;

    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /** @var Config */
    private $config;

    /**
     * @param Engine $app
     */
    public function __construct(Engine $app, SimplePdo $db, Session $session, Config $config)
    {
        $this->app = $app;
        $this->db = $db;
        $this->session = $session;
        $this->config = $config;
    }

    public function index(): void
    {
        $this->render($this->currentUser() === null ? 'login' : 'authenticated');
    }

    public function registerPage(): void
    {
        $this->render($this->currentUser() === null ? 'register' : 'authenticated');
    }

    public function loginPage(): void
    {
        $this->render($this->currentUser() === null ? 'login' : 'authenticated');
    }

    public function forgotPasswordPage(): void
    {
        $this->render($this->currentUser() === null ? 'forgot' : 'authenticated');
    }

    public function resetPasswordPage(): void
    {
        if ($this->currentUser() !== null) {
            $this->render('authenticated');
            return;
        }

        $token = $this->queryValue('token');
        $this->render('reset', null, null, $token);
    }

    public function register(): void
    {
        if (!$this->hasValidCsrfToken()) {
            $this->render('register', 'Votre session a expiré. Veuillez réessayer.');
            return;
        }

        $email = $this->normalizedEmail($this->postValue('email'));
        $firstName = trim($this->postValue('first_name'));
        $lastName = trim($this->postValue('last_name'));
        $password = $this->postValue('password');
        $confirmation = $this->postValue('password_confirmation');

        if (
            $firstName === ''
            || $lastName === ''
            || $this->characterLength($firstName) > 255
            || $this->characterLength($lastName) > 255
        ) {
            $this->render(
                'register',
                'Le prénom et le nom sont obligatoires et ne doivent pas dépasser 255 caractères.',
                null,
                null,
                $email,
                $firstName,
                $lastName
            );
            return;
        }

        if (!$this->isValidEmail($email)) {
            $this->render('register', 'Veuillez saisir une adresse e-mail valide.', null, null, $email, $firstName, $lastName);
            return;
        }

        if (!$this->isValidPassword($password)) {
            $this->render('register', 'Le mot de passe doit contenir au moins 12 caractères et 72 octets maximum.', null, null, $email, $firstName, $lastName);
            return;
        }

        if ($password !== $confirmation) {
            $this->render('register', 'Les deux mots de passe ne correspondent pas.', null, null, $email, $firstName, $lastName);
            return;
        }

        $existing = $this->db->runQuery(
            'SELECT id FROM users WHERE email = ?',
            [$email]
        )->fetch(PDO::FETCH_ASSOC);

        if (is_array($existing)) {
            $this->render('register', 'Un compte existe déjà avec cette adresse e-mail.', null, null, $email, $firstName, $lastName);
            return;
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $this->db->runQuery(
            'INSERT INTO users (first_name, last_name, email, password_hash, created_at, updated_at, role, is_active)
             VALUES (?, ?, ?, ?, ?, ?, \'client\', 1)',
            [$firstName, $lastName, $email, $passwordHash, gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s')]
        );

        $userId = $this->db->lastInsertId();
        if (!is_string($userId) || preg_match('/^[1-9][0-9]*$/', $userId) !== 1) {
            throw new RuntimeException('Unable to retrieve the newly created user ID.');
        }

        $this->startAuthenticatedSession((int) $userId, $email, 'client');
        $this->redirectWithFlash('Compte créé avec succès.');
    }

    public function login(): void
    {
        if (!$this->hasValidCsrfToken()) {
            $this->render('login', 'Votre session a expiré. Veuillez réessayer.');
            return;
        }

        $email = $this->normalizedEmail($this->postValue('email'));
        $password = $this->postValue('password');
        $user = $this->db->runQuery(
            'SELECT id, email, password_hash, role FROM users WHERE email = ?',
            [$email]
        )->fetch(PDO::FETCH_ASSOC);

        if (!is_array($user) || !password_verify($password, (string) $user['password_hash'])) {
            $this->render('login', 'Adresse e-mail ou mot de passe incorrect.', null, null, $email);
            return;
        }

        $this->startAuthenticatedSession(
            (int) $user['id'],
            (string) $user['email'],
            (string) $user['role']
        );
        $this->redirectWithFlash('Vous êtes maintenant connecté.');
    }

    public function logout(): void
    {
        if (!$this->hasValidCsrfToken()) {
            $this->render('authenticated', 'Votre session a expiré. Veuillez actualiser la page.');
            return;
        }

        $this->session->clear();
        $this->session->regenerate(true);
        $this->ensureCsrfToken();
        $this->redirectWithFlash('Vous avez été déconnecté.');
    }

    public function requestPasswordReset(): void
    {
        if (!$this->hasValidCsrfToken()) {
            $this->render('forgot', 'Votre session a expiré. Veuillez réessayer.');
            return;
        }

        $emailSettings = $this->resetEmailSettings();
        $email = $this->normalizedEmail($this->postValue('email'));
        if ($this->isValidEmail($email)) {
            $user = $this->db->runQuery(
                'SELECT email FROM users WHERE email = ?',
                [$email]
            )->fetch(PDO::FETCH_ASSOC);

            if (is_array($user)) {
                $token = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $token);
                $expiresAt = gmdate('Y-m-d H:i:s', time() + 3600);

                $this->db->runQuery('DELETE FROM password_reset_tokens WHERE email = ?', [$email]);
                $this->db->runQuery(
                    'INSERT INTO password_reset_tokens (email, token_hash, expires_at) VALUES (?, ?, ?)',
                    [$email, $tokenHash, $expiresAt]
                );

                $this->sendResetEmail(
                    $email,
                    $token,
                    $emailSettings['from_email'],
                    $emailSettings['reset_base_url']
                );
            }
        }

        $this->render(
            'forgot',
            null,
            'Si un compte correspond à cette adresse, un lien de réinitialisation lui a été envoyé.'
        );
    }

    public function resetPassword(): void
    {
        if (!$this->hasValidCsrfToken()) {
            $this->render('reset', 'Votre session a expiré. Veuillez réessayer.', null, $this->postValue('token'));
            return;
        }

        $token = $this->postValue('token');
        $password = $this->postValue('password');
        $confirmation = $this->postValue('password_confirmation');

        if (!$this->isValidPassword($password)) {
            $this->render('reset', 'Le mot de passe doit contenir au moins 12 caractères et 72 octets maximum.', null, $token);
            return;
        }

        if ($password !== $confirmation) {
            $this->render('reset', 'Les deux mots de passe ne correspondent pas.', null, $token);
            return;
        }

        $reset = $this->db->runQuery(
            'SELECT email, token_hash, expires_at FROM password_reset_tokens WHERE token_hash = ?',
            [hash('sha256', $token)]
        )->fetch(PDO::FETCH_ASSOC);

        $expiresAt = is_array($reset) ? strtotime((string) $reset['expires_at'] . ' UTC') : false;
        if (!is_array($reset) || $expiresAt === false || $expiresAt < time()) {
            $this->render(
                'reset',
                'Ce lien est invalide ou a expiré. Demandez un nouveau lien de réinitialisation.',
                null,
                ''
            );
            return;
        }

        $this->db->runQuery(
            'UPDATE users SET password_hash = ?, updated_at = ? WHERE email = ?',
            [password_hash($password, PASSWORD_DEFAULT), gmdate('Y-m-d H:i:s'), $reset['email']]
        );
        $this->db->runQuery('DELETE FROM password_reset_tokens WHERE email = ?', [$reset['email']]);

        $this->session->clear();
        $this->session->regenerate(true);
        $this->ensureCsrfToken();
        $this->redirectWithFlash('Votre mot de passe a été modifié. Vous pouvez vous connecter.');
    }

    private function render(
        string $mode,
        ?string $error = null,
        ?string $notice = null,
        ?string $token = null,
        string $email = '',
        string $firstName = '',
        string $lastName = ''
    ): void {
        if ($notice === null) {
            $notice = $this->takeFlash();
        }

        $this->app->render('auth', [
            'mode' => $mode,
            'csrf_token' => $this->ensureCsrfToken(),
            'error' => $error,
            'notice' => $notice,
            'token' => $token ?? '',
            'email' => $email,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'user_email' => $this->currentUser(),
            'auth_role' => $this->currentRole(),
        ]);
    }

    private function currentUser(): ?string
    {
        $email = $this->session->get('auth_email');
        return is_string($email) ? $email : null;
    }

    private function currentRole(): ?string
    {
        $role = $this->session->get('auth_role');
        return is_string($role) ? $role : null;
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

    private function hasValidCsrfToken(): bool
    {
        $expected = $this->session->get('csrf_token');
        $submitted = $this->postValue('csrf_token');

        return is_string($expected)
            && $expected !== ''
            && $submitted !== ''
            && hash_equals($expected, $submitted);
    }

    private function postValue(string $key): string
    {
        $data = $this->app->request()->data->getData();
        $value = $data[$key] ?? '';
        return is_string($value) ? $value : '';
    }

    private function queryValue(string $key): string
    {
        $query = $this->app->request()->query->getData();
        $value = $query[$key] ?? '';
        return is_string($value) ? trim($value) : '';
    }

    private function normalizedEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    private function isValidEmail(string $email): bool
    {
        return strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    private function isValidPassword(string $password): bool
    {
        $characterCount = function_exists('mb_strlen')
            ? mb_strlen($password, 'UTF-8')
            : strlen($password);

        return $characterCount >= 12 && strlen($password) <= 72;
    }

    private function characterLength(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }

    private function startAuthenticatedSession(int $userId, string $email, string $role): void
    {
        $this->session->regenerate(true);
        $this->session->set('auth_user_id', $userId);
        $this->session->set('auth_email', $email);
        $this->session->set('auth_role', $role);
        $this->session->set('csrf_token', bin2hex(random_bytes(32)));
    }

    private function redirectWithFlash(string $message): void
    {
        $this->session->set('auth_flash', $message);
        $this->app->redirect($this->config->baseUrl());
    }

    private function takeFlash(): ?string
    {
        $message = $this->session->get('auth_flash');
        $this->session->delete('auth_flash');
        return is_string($message) ? $message : null;
    }

    /**
     * @return array{from_email:string,reset_base_url:string}
     */
    private function resetEmailSettings(): array
    {
        $fromEmail = (string) $this->config->get('auth.from_email', '');
        if (filter_var($fromEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('Configure auth.from_email with a valid sender address to enable password reset.');
        }

        if (!function_exists('mail')) {
            throw new RuntimeException('PHP mail delivery is not available.');
        }

        $publicUrl = rtrim((string) $this->config->get('auth.public_url', ''), '/');
        $urlParts = parse_url($publicUrl);
        if (
            filter_var($publicUrl, FILTER_VALIDATE_URL) === false
            || !is_array($urlParts)
            || !isset($urlParts['scheme'], $urlParts['host'])
            || !in_array($urlParts['scheme'], ['http', 'https'], true)
            || isset($urlParts['user'])
            || isset($urlParts['pass'])
            || isset($urlParts['query'])
            || isset($urlParts['fragment'])
            || (isset($urlParts['path']) && $urlParts['path'] !== '' && $urlParts['path'] !== '/')
            || ($this->config->env() !== 'development' && $urlParts['scheme'] !== 'https')
        ) {
            throw new RuntimeException('Configure auth.public_url with the trusted public origin for password reset links.');
        }

        return [
            'from_email' => $fromEmail,
            'reset_base_url' => $publicUrl . $this->config->baseUrl() . 'reset-password?token=',
        ];
    }

    private function sendResetEmail(
        string $email,
        string $token,
        string $fromEmail,
        string $resetBaseUrl
    ): void {
        $resetUrl = $resetBaseUrl . rawurlencode($token);
        $subject = '=?UTF-8?B?' . base64_encode('Réinitialisation de votre mot de passe') . '?=';
        $body = "Bonjour,\n\n"
            . "Pour choisir un nouveau mot de passe, ouvrez ce lien dans l'heure :\n"
            . $resetUrl
            . "\n\nSi vous n'êtes pas à l'origine de cette demande, ignorez ce message.";
        $headers = "From: {$fromEmail}\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n";

        if (!mail($email, $subject, $body, $headers)) {
            $this->db->runQuery('DELETE FROM password_reset_tokens WHERE email = ?', [$email]);
            throw new RuntimeException('The password reset email could not be sent.');
        }
    }
}
