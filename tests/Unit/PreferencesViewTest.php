<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\Translator;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

class PreferencesViewTest extends TestCase
{
    public function testPreferencesFormShowsLanguageAndNotificationControls(): void
    {
        $html = $this->renderPreferences('fr', 1);

        $this->assertStringContainsString('Français', $html);
        $this->assertStringContainsString('Malagasy', $html);
        $this->assertStringContainsString('name="notifications_enabled"', $html);
        $this->assertStringContainsString('checked', $html);
    }

    public function testPreferencesFormReflectsSavedLanguageAndNotificationState(): void
    {
        $html = $this->renderPreferences('mg', 0);

        $this->assertStringContainsString('<html lang="mg">', $html);
        $this->assertStringContainsString('Safidy', $html);
        $this->assertStringNotContainsString('checked', $html);
    }

    private function renderPreferences(string $language, int $notificationsEnabled): string
    {
        $loader = new FilesystemLoader(dirname(__DIR__, 2) . '/app/views');
        $twig = new Environment($loader);
        $translator = new Translator();
        $translator->setLanguage($language);
        $twig->addFunction(new TwigFunction('t', [$translator, 'translate']));

        return $twig->render('preferences.twig', [
            'base_url' => '/',
            'language' => $language,
            'auth_role' => 'client',
            'csrf_token' => 'test-token',
            'preferences' => [
                'language' => $language,
                'notifications_enabled' => $notificationsEnabled,
            ],
            'error' => null,
            'notice' => null,
        ]);
    }
}
