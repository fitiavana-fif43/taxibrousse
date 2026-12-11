<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class ClientLayoutTest extends TestCase
{
    public function testClientNavigationLinksAndLogoutAreAvailableOnHomePage(): void
    {
        $html = $this->renderHome('client');

        $this->assertStringContainsString('href="/mes-reservations">Mes réservations', $html);
        $this->assertStringContainsString('href="/historique">Historique', $html);
        $this->assertStringContainsString('href="/profil">Mon profil', $html);
        $this->assertStringContainsString('action="/logout"', $html);
        $this->assertStringContainsString('name="csrf_token" value="test-token"', $html);
        $this->assertStringContainsString('>Déconnexion</button>', $html);
    }

    public function testAdminCanLogoutFromHomePage(): void
    {
        $html = $this->renderHome('admin');

        $this->assertStringContainsString('href="/admin/trajets">Administration', $html);
        $this->assertStringContainsString('href="/admin/reservations">Réservations', $html);
        $this->assertStringContainsString('action="/logout"', $html);
        $this->assertStringContainsString('>Déconnexion</button>', $html);
    }

    private function renderHome(string $authRole): string
    {
        $loader = new FilesystemLoader(dirname(__DIR__, 2) . '/app/views');
        $twig = new Environment($loader);

        return $twig->render('home.twig', [
            'base_url' => '/',
            'auth_role' => $authRole,
            'csrf_token' => 'test-token',
            'trajets' => [],
        ]);
    }
}
