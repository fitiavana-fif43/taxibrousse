<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class AdminReservationViewTest extends TestCase
{
    public function testReservationListShowsClientAndTripDetails(): void
    {
        $html = $this->renderReservations([[
            'reference' => 'TB-ABC123',
            'first_name' => 'Miora',
            'last_name' => 'Client',
            'email' => 'miora@example.test',
            'origin' => 'Antananarivo',
            'destination' => 'Toamasina',
            'departure_at' => '2026-12-15 08:00:00',
            'seats' => 2,
            'unit_price' => 45000,
            'created_at' => '2026-12-10 08:00:00',
        ]]);

        $this->assertStringContainsString('TB-ABC123', $html);
        $this->assertStringContainsString('Miora Client', $html);
        $this->assertStringContainsString('miora@example.test', $html);
        $this->assertStringContainsString('Antananarivo → Toamasina', $html);
        $this->assertStringContainsString('90 000 Ar', $html);
    }

    public function testReservationListShowsAnEmptyState(): void
    {
        $html = $this->renderReservations([]);

        $this->assertStringContainsString('Aucune réservation client', $html);
        $this->assertStringContainsString('Réservations enregistrées : <strong>0</strong>', $html);
    }

    /**
     * @param array<int,array<string,mixed>> $reservations
     */
    private function renderReservations(array $reservations): string
    {
        $loader = new FilesystemLoader(dirname(__DIR__, 2) . '/app/views');
        $twig = new Environment($loader);

        return $twig->render('admin/reservations/index.twig', [
            'base_url' => '/',
            'reservations' => $reservations,
            'reservation_count' => count($reservations),
        ]);
    }
}
