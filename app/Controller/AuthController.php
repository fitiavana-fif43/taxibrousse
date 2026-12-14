<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Config;
use App\Utils\CsrfToken;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;
use PDO;
use PDOException;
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

    public function resetPasswordCodePage(): void
    {
        if ($this->currentUser() !== null) {
            $this->render('authenticated');
            return;
        }

        $email = $this->normalizedEmail($this->queryValue('email'));
        if (!$this->isValidEmail($email)) {
            $email = '';
        }

        $this->render('reset-code', null, null, null, $email);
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
            'SELECT id, email, password_hash, role, is_active FROM users WHERE email = ?',
            [$email]
        )->fetch(PDO::FETCH_ASSOC);

        if (
            !is_array($user)
            || (int) $user['is_active'] !== 1
            || !password_verify($password, (string) $user['password_hash'])
        ) {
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

        $email = $this->normalizedEmail($this->postValue('email'));
        if ($this->isValidEmail($email)) {
            $user = $this->db->runQuery(
                'SELECT email, role FROM users WHERE email = ? AND is_active = 1',
                [$email]
            )->fetch(PDO::FETCH_ASSOC);

            if (is_array($user) && $user['role'] === 'client') {
                try {
                    $this->recordClientResetRequest($email);
                } catch (PDOException $exception) {
                    error_log('Unable to store a client password reset request: ' . $exception->getMessage());
                }
            } elseif (is_array($user) && $user['role'] === 'admin') {
                try {
                    $emailSettings = $this->resetEmailSettings();
                    $this->sendAdminResetEmail($email, $emailSettings);
                } catch (RuntimeException $exception) {
                    error_log('Admin password reset email is unavailable: ' . $exception->getMessage());
                }
            }
        }

        $this->render(
            'forgot',
            null,
            'Si un compte correspond à cette adresse, la demande a été prise en compte. Les demandes des clients sont vérifiées par l’administration, qui leur communiquera un code. Pour protéger les comptes, cette réponse est identique quelle que soit l’adresse.',
            null,
            $email
        );
    }

    public function resetPasswordWithCode(): void
    {
        if ($this->currentUser() !== null) {
            $this->render('authenticated');
            return;
        }

        if (!$this->hasValidCsrfToken()) {
            $this->render('reset-code', 'Votre session a expiré. Veuillez réessayer.', null, null, $this->normalizedEmail($this->postValue('email')));
            return;
        }

        $email = $this->normalizedEmail($this->postValue('email'));
        $code = trim($this->postValue('code'));
        $password = $this->postValue('password');
        $confirmation = $this->postValue('password_confirmation');

        if (!$this->isValidEmail($email) || preg_match('/^[0-9]{6}$/', $code) !== 1) {
            $this->render('reset-code', 'Adresse e-mail ou code invalide, expiré ou déjà utilisé.', null, null, $email);
            return;
        }

        if (!$this->isValidPassword($password)) {
            $this->render('reset-code', 'Le mot de passe doit contenir au moins 12 caractères et 72 octets maximum.', null, null, $email);
            return;
        }

        if ($password !== $confirmation) {
            $this->render('reset-code', 'Les deux mots de passe ne correspondent pas.', null, null, $email);
            return;
        }

        try {
            $reset = $this->db->transaction(function (SimplePdo $db) use ($email, $code, $password): bool {
                $selectSql = 'SELECT r.id, r.code_hash, r.expires_at, r.attempts, r.used_at
                              FROM password_reset_requests r
                              JOIN users u ON u.email = r.email
                              WHERE r.email = ? AND u.role = \'client\' AND u.is_active = 1';
                if ($this->config->get('database.driver', 'sqlite') === 'mysql') {
                    $selectSql .= ' FOR UPDATE';
                }

                $request = $db->runQuery($selectSql, [$email])->fetch(PDO::FETCH_ASSOC);
                $expiresAt = is_array($request) && is_string($request['expires_at'])
                    ? strtotime($request['expires_at'] . ' UTC')
                    : false;

                if (
                    !is_array($request)
                    || $request['used_at'] !== null
                    || !is_string($request['code_hash'])
                    || (int) $request['attempts'] >= 5
                    || $expiresAt === false
                    || $expiresAt < time()
                ) {
                    return false;
                }

                if (!password_verify($code, $request['code_hash'])) {
                    $db->runQuery(
                        'UPDATE password_reset_requests
                         SET attempts = attempts + 1
                         WHERE id = ? AND used_at IS NULL AND attempts < 5',
                        [(int) $request['id']]
                    );
                    return false;
                }

                $now = gmdate('Y-m-d H:i:s');
                $consumed = $db->runQuery(
                    'UPDATE password_reset_requests
                     SET used_at = ?, code_hash = NULL
                     WHERE id = ? AND used_at IS NULL AND code_hash = ? AND attempts < 5 AND expires_at >= ?',
                    [$now, (int) $request['id'], $request['code_hash'], $now]
                );
                if ($consumed->rowCount() !== 1) {
                    return false;
                }

                $updated = $db->runQuery(
                    'UPDATE users SET password_hash = ?, updated_at = ?
                     WHERE email = ? AND role = \'client\' AND is_active = 1',
                    [password_hash($password, PASSWORD_DEFAULT), $now, $email]
                );
                if ($updated->rowCount() !== 1) {
                    throw new RuntimeException('The password reset user could not be updated.');
                }

                $db->runQuery('DELETE FROM password_reset_tokens WHERE email = ?', [$email]);
                return true;
            });
        } catch (PDOException $exception) {
            error_log('Client password reset failed: ' . $exception->getMessage());
            $this->render('reset-code', 'La réinitialisation a échoué. Veuillez réessayer plus tard.', null, null, $email);
            return;
        } catch (RuntimeException $exception) {
            error_log('Client password reset failed: ' . $exception->getMessage());
            $this->render('reset-code', 'La réinitialisation a échoué. Veuillez réessayer plus tard.', null, null, $email);
            return;
        }

        if (!$reset) {
            $this->render(
                'reset-code',
                'Le code est invalide, expiré ou a atteint la limite d’essais. Demandez un nouveau code à l’administration.',
                null,
                null,
                $email
            );
            return;
        }

        $this->session->clear();
        $this->session->regenerate(true);
        $this->ensureCsrfToken();
        $this->redirectWithFlash('Votre mot de passe a été modifié. Vous pouvez vous connecter.');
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
            'SELECT r.email, r.token_hash, r.expires_at
             FROM password_reset_tokens r
             JOIN users u ON u.email = r.email
             WHERE r.token_hash = ? AND u.role = \'admin\' AND u.is_active = 1',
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

        $template = in_array($mode, ['login', 'register'], true) ? $mode : 'auth';
        $this->app->render($template, [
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
        return CsrfToken::ensure($this->session);
    }

    private function hasValidCsrfToken(): bool
    {
        return CsrfToken::isValid($this->session, $this->postValue('csrf_token'));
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

    private function recordClientResetRequest(string $email): void
    {
        $request = $this->db->runQuery(
            'SELECT id, requested_at, code_hash, expires_at, used_at
             FROM password_reset_requests WHERE email = ?',
            [$email]
        )->fetch(PDO::FETCH_ASSOC);
        if (is_array($request)) {
            $requestedAt = strtotime((string) $request['requested_at'] . ' UTC');
            $expiresAt = is_string($request['expires_at'])
                ? strtotime($request['expires_at'] . ' UTC')
                : false;
            if (
                $request['used_at'] === null
                && is_string($request['code_hash'])
                && $expiresAt !== false
                && $expiresAt > time()
            ) {
                return;
            }
            if ($requestedAt !== false && $requestedAt > time() - 60) {
                return;
            }

            $this->db->runQuery(
                'UPDATE password_reset_requests
                 SET requested_at = ?, code_hash = NULL, expires_at = NULL, attempts = 0,
                     issued_by = NULL, used_at = NULL
                 WHERE id = ?',
                [gmdate('Y-m-d H:i:s'), (int) $request['id']]
            );
            return;
        }

        $this->db->runQuery(
            'INSERT INTO password_reset_requests (email, requested_at) VALUES (?, ?)',
            [$email, gmdate('Y-m-d H:i:s')]
        );
    }

    /**
     * @param array{from_email:string,reset_base_url:string,smtp_host:string,smtp_port:int,smtp_username:string,smtp_password:string,smtp_encryption:string} $emailSettings
     */
    private function sendAdminResetEmail(string $email, array $emailSettings): void
    {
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
            $emailSettings['reset_base_url'],
            $emailSettings
        );
    }

    private function takeFlash(): ?string
    {
        $message = $this->session->get('auth_flash');
        $this->session->delete('auth_flash');
        return is_string($message) ? $message : null;
    }

    /**
     * @return array{from_email:string,reset_base_url:string,smtp_host:string,smtp_port:int,smtp_username:string,smtp_password:string,smtp_encryption:string}
     */
    private function resetEmailSettings(): array
    {
        $fromEmail = (string) $this->config->get('auth.from_email', '');
        if (filter_var($fromEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('Configurez AUTH_FROM_EMAIL avec une adresse d’expédition valide pour activer la réinitialisation du mot de passe.');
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
            throw new RuntimeException('Configurez AUTH_PUBLIC_URL avec l’adresse publique HTTPS de votre site pour créer les liens de réinitialisation.');
        }

        $smtpHost = trim((string) $this->config->get('mail.host', ''));
        $smtpPort = $this->config->get('mail.port', 0);
        $smtpUsername = trim((string) $this->config->get('mail.username', ''));
        $smtpPassword = (string) $this->config->get('mail.password', '');
        $smtpEncryption = strtolower(trim((string) $this->config->get('mail.encryption', '')));
        $missingMailSettings = [];
        if ($smtpHost === '') {
            $missingMailSettings[] = 'MAIL_HOST';
        }
        if (!is_int($smtpPort) || $smtpPort < 1 || $smtpPort > 65535) {
            $missingMailSettings[] = 'MAIL_PORT';
        }
        if (filter_var($smtpUsername, FILTER_VALIDATE_EMAIL) === false) {
            $missingMailSettings[] = 'MAIL_USERNAME';
        }
        if ($smtpPassword === '') {
            $missingMailSettings[] = 'MAIL_PASSWORD';
        } elseif ($smtpHost === 'smtp.gmail.com' && strlen($smtpPassword) !== 16) {
            $missingMailSettings[] = 'MAIL_PASSWORD (le mot de passe d’application Gmail doit contenir 16 caractères, sans espaces)';
        }
        if (!in_array($smtpEncryption, ['tls', 'ssl'], true)) {
            $missingMailSettings[] = 'MAIL_ENCRYPTION';
        }

        if ($missingMailSettings !== []) {
            throw new RuntimeException(
                'Paramètre(s) SMTP manquant(s) ou invalide(s) dans .env : '
                . implode(', ', $missingMailSettings)
                . '. Pour Gmail, utilisez smtp.gmail.com, le port 587, TLS et un mot de passe d’application Google.'
            );
        }

        return [
            'from_email' => $fromEmail,
            'reset_base_url' => $publicUrl . $this->config->baseUrl() . 'reset-password?token=',
            'smtp_host' => $smtpHost,
            'smtp_port' => $smtpPort,
            'smtp_username' => $smtpUsername,
            'smtp_password' => $smtpPassword,
            'smtp_encryption' => $smtpEncryption,
        ];
    }

    /**
     * @param array{smtp_host:string,smtp_port:int,smtp_username:string,smtp_password:string,smtp_encryption:string} $emailSettings
     */
    private function sendResetEmail(
        string $email,
        string $token,
        string $fromEmail,
        string $resetBaseUrl,
        array $emailSettings
    ): void {
        $resetUrl = $resetBaseUrl . rawurlencode($token);
        $body = "Bonjour,\n\n"
            . "Pour choisir un nouveau mot de passe, ouvrez ce lien dans l'heure :\n"
            . $resetUrl
            . "\n\nSi vous n'êtes pas à l'origine de cette demande, ignorez ce message.";

        try {
            $this->sendResetMessage(
                $email,
                'Réinitialisation de votre mot de passe',
                $body,
                $fromEmail,
                $emailSettings
            );
        } catch (PHPMailerException $exception) {
            $this->db->runQuery('DELETE FROM password_reset_tokens WHERE email = ?', [$email]);
            error_log('Password reset SMTP delivery failed: ' . $exception->getMessage());
        }
    }

    /**
     * @param array{smtp_host:string,smtp_port:int,smtp_username:string,smtp_password:string,smtp_encryption:string} $emailSettings
     */
    private function sendResetMessage(
        string $email,
        string $subject,
        string $body,
        string $fromEmail,
        array $emailSettings
    ): void {
        $mailer = new PHPMailer(true);
        $mailer->isSMTP();
        $mailer->Host = $emailSettings['smtp_host'];
        $mailer->Port = $emailSettings['smtp_port'];
        $mailer->SMTPAuth = true;
        $mailer->Username = $emailSettings['smtp_username'];
        $mailer->Password = $emailSettings['smtp_password'];
        $mailer->SMTPSecure = $emailSettings['smtp_encryption'] === 'ssl'
            ? PHPMailer::ENCRYPTION_SMTPS
            : PHPMailer::ENCRYPTION_STARTTLS;
        $mailer->CharSet = PHPMailer::CHARSET_UTF8;
        $mailer->setFrom($fromEmail, 'Taxi Brousse');
        $mailer->addAddress($email);
        $mailer->Subject = $subject;
        $mailer->Body = $body;

        if (!$mailer->send()) {
            throw new PHPMailerException($mailer->ErrorInfo);
        }
    }
}
