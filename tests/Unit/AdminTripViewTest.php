<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class AdminTripViewTest extends TestCase
{
    public function testEmptyTripPageLinksToFirstTripFormAndRegisteredCustomers(): void
    {
        $loader = new FilesystemLoader(dirname(__DIR__, 2) . '/app/views');
        $twig = new Environment($loader);
        $html = $twig->render('admin/trips/index.twig', [
            'base_url' => '/',
            'csp_nonce' => 'test-nonce',
            'trips' => [],
            'csrf_token' => 'test-token',
            'notice' => null,
            'error' => null,
        ]);

        $this->assertStringContainsString('href="/admin/trajets/new">Créer le premier trajet</a>', $html);
        $this->assertStringContainsString('href="/customers">Clients inscrits</a>', $html);
    }
}
