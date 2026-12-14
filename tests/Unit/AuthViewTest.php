<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class AuthViewTest extends TestCase
{
    public function testForgotPasswordPageUsesRecoveryLayoutAndInstructions(): void
    {
        $loader = new FilesystemLoader(dirname(__DIR__, 2) . '/app/views');
        $twig = new Environment($loader);
        $html = $twig->render('auth.twig', [
            'base_url' => '/',
            'mode' => 'forgot',
            'csrf_token' => 'test-token',
            'email' => 'client@example.test',
            'error' => null,
            'notice' => 'Demande prise en compte.',
            'user_email' => null,
            'auth_role' => null,
        ]);

        $this->assertStringContainsString('auth-card-forgot', $html);
        $this->assertStringContainsString('recovery-icon', $html);
        $this->assertStringContainsString('Envoyer ma demande', $html);
        $this->assertStringContainsString('Saisir mon code de réinitialisation', $html);
        $this->assertStringContainsString('value="client@example.test"', $html);
        $this->assertStringContainsString('/reset-password/code?email=client%40example.test', $html);
        $this->assertStringContainsString('Demande prise en compte.', $html);
    }

    public function testClientResetCodePageShowsCodeAndNewPasswordFields(): void
    {
        $loader = new FilesystemLoader(dirname(__DIR__, 2) . '/app/views');
        $twig = new Environment($loader);
        $html = $twig->render('auth.twig', [
            'base_url' => '/',
            'mode' => 'reset-code',
            'csrf_token' => 'test-token',
            'email' => 'client@example.test',
            'error' => null,
            'notice' => null,
            'user_email' => null,
            'auth_role' => null,
        ]);

        $this->assertStringContainsString('action="/reset-password/code"', $html);
        $this->assertStringContainsString('name="code"', $html);
        $this->assertStringContainsString('pattern="[0-9]{6}"', $html);
        $this->assertStringContainsString('name="password_confirmation"', $html);
        $this->assertStringContainsString('client@example.test', $html);
    }
}
