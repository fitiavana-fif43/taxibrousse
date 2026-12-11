<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class CustomerViewTest extends TestCase
{
    public function testLegacyUserRoleIsDisplayedAsAClient(): void
    {
        $loader = new FilesystemLoader(dirname(__DIR__, 2) . '/app/views');
        $twig = new Environment($loader);
        $html = $twig->render('customers/show.twig', [
            'base_url' => '/',
            'csp_nonce' => 'test-nonce',
            'customer' => [
                'id' => 1,
                'first_name' => 'Tiana',
                'last_name' => 'User',
                'email' => 'legacy-user@example.test',
                'created_at' => '2026-12-10 08:00:00',
                'updated_at' => '2026-12-10 08:00:00',
                'role' => 'user',
                'is_active' => 1,
            ],
            'notice' => null,
            'error' => null,
            'csrf_token' => 'test-token',
        ]);

        $this->assertStringContainsString('<dd>Client</dd>', $html);
    }
}
