<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\Translator;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

class ClientLayoutTest extends TestCase
{
    public function testClientNavigationLinksAndLogoutAreAvailableOnHomePage(): void
    {
        $html = $this->renderHome('client');

        $this->assertStringContainsString('href="/mes-reservations">Mes réservations', $html);
        $this->assertStringContainsString('href="/historique">Historique', $html);
        $this->assertStringContainsString('href="/profil">Mon profil', $html);
        $this->assertStringContainsString('href="/preferences">Préférences', $html);
        $this->assertStringContainsString('action="/logout"', $html);
        $this->assertStringContainsString('name="csrf_token" value="test-token"', $html);
        $this->assertStringContainsString('>Déconnexion</button>', $html);
        $this->assertStringContainsString('js/network-resilient-forms.js', $html);
    }

    public function testAdminCanLogoutFromHomePage(): void
    {
        $html = $this->renderHome('admin');

        $this->assertStringContainsString('href="/admin/trajets">Administration', $html);
        $this->assertStringContainsString('href="/admin/reservations">Réservations', $html);
        $this->assertStringContainsString('action="/logout"', $html);
        $this->assertStringContainsString('>Déconnexion</button>', $html);
    }

    public function testClientNavigationUsesSavedLanguage(): void
    {
        $html = $this->renderHome('client', 'mg');

        $this->assertStringContainsString('<html lang="mg">', $html);
        $this->assertStringContainsString('href="/">Fandraisana', $html);
        $this->assertStringContainsString('href="/preferences">Safidy', $html);
    }

    private function renderHome(string $authRole, string $language = 'fr'): string
    {
        $loader = new FilesystemLoader(dirname(__DIR__, 2) . '/app/views');
        $twig = new Environment($loader);
        $translator = new Translator();
        $translator->setLanguage($language);
        $twig->addFunction(new TwigFunction('t', [$translator, 'translate']));

        return $twig->render('home.twig', [
            'base_url' => '/',
            'auth_role' => $authRole,
            'csrf_token' => 'test-token',
            'language' => $language,
            'trajets' => [],
        ]);
    }
}
