<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class AdminPasswordResetViewTest extends TestCase
{
    public function testDashboardShowsGeneratedCodeOnceAndProvidesClientAction(): void
    {
        $loader = new FilesystemLoader(dirname(__DIR__, 2) . '/app/views');
        $twig = new Environment($loader);
        $html = $twig->render('admin/password-reset-requests/index.twig', [
            'base_url' => '/',
            'requests' => [
                [
                    'id' => 17,
                    'email' => 'client@example.test',
                    'requested_at' => '2026-12-14 10:00:00',
                    'expires_at' => null,
                    'attempts' => 0,
                ],
            ],
            'csrf_token' => 'csrf-test',
            'notice' => 'Le code est prêt.',
            'error' => null,
            'generated_code' => '042681',
            'generated_email' => 'client@example.test',
        ]);

        $this->assertStringContainsString('042681', $html);
        $this->assertStringContainsString('valable 15 minutes', $html);
        $this->assertStringContainsString('client@example.test', $html);
        $this->assertStringContainsString('action="/admin/password-reset-requests/generate-code"', $html);
        $this->assertStringContainsString('name="request_id" value="17"', $html);
        $this->assertStringContainsString('name="csrf_token" value="csrf-test"', $html);
    }
}
