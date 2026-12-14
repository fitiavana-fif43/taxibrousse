<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\Translator;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

class ClientPagesViewTest extends TestCase
{
    public function testAdminDoesNotSeeReservationButtonOnTripDetails(): void
    {
        $html = $this->renderTripDetails('admin');

        $this->assertStringNotContainsString('Continuer vers la réservation', $html);
    }

    public function testClientCanContinueToReservationFromTripDetails(): void
    {
        $html = $this->renderTripDetails('client');

        $this->assertStringContainsString('Continuer vers la réservation', $html);
    }

    public function testTripDetailsUsesTheSelectedLanguage(): void
    {
        $html = $this->renderTripDetails('client', 'mg');

        $this->assertStringContainsString('ANTSIPIRIAN’NY DIA', $html);
        $this->assertStringContainsString('Hanohy hamandrika', $html);
    }

    public function testAdminTripManagementPageLinksToTheirProfile(): void
    {
        $loader = new FilesystemLoader(dirname(__DIR__, 2) . '/app/views');
        $twig = new Environment($loader);
        $html = $twig->render('admin/trips/index.twig', [
            'base_url' => '/',
            'csrf_token' => 'test-token',
            'trips' => [],
            'notice' => null,
            'error' => null,
        ]);

        $this->assertStringContainsString('href="/profil">Mon profil</a>', $html);
    }

    private function renderTripDetails(string $authRole, string $language = 'fr'): string
    {
        $loader = new FilesystemLoader(dirname(__DIR__, 2) . '/app/views');
        $twig = new Environment($loader);
        $translator = new Translator();
        $translator->setLanguage($language);
        $twig->addFunction(new TwigFunction('t', [$translator, 'translate']));

        return $twig->render('trajet-details.twig', [
            'base_url' => '/',
            'auth_role' => $authRole,
            'csrf_token' => 'test-token',
            'language' => $language,
            'trajet' => [
                'id' => 1,
                'origin' => 'Antananarivo',
                'destination' => 'Toamasina',
                'departure_at' => '2026-12-12 08:00:00',
                'arrival_at' => null,
                'operator_name' => 'Coopérative Test',
                'vehicle_name' => 'Minibus',
                'seats_available' => 12,
                'price' => 45000,
            ],
        ]);
    }
}
