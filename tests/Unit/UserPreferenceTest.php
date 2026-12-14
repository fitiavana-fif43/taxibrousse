<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\PreferenceController;
use App\Middleware\UserPreferenceMiddleware;
use App\Utils\Config;
use App\Utils\Translator;
use flight\database\SimplePdo;
use flight\Engine;
use flight\net\Request;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class UserPreferenceTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /** @var string */
    private $sessionPath;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->runQuery(
            'CREATE TABLE user_preferences (
                user_id INTEGER PRIMARY KEY,
                language TEXT NOT NULL DEFAULT \'fr\' CHECK (language IN (\'fr\', \'mg\')),
                notifications_enabled INTEGER NOT NULL DEFAULT 1
                    CHECK (notifications_enabled IN (0, 1))
            )'
        );

        $this->sessionPath = sys_get_temp_dir() . '/flight-user-preference-test-' . bin2hex(random_bytes(8));
        $this->session = $this->newSession();
        $this->session->set('auth_user_id', 7);
        $this->session->set('auth_email', 'client@example.test');
        $this->session->set('csrf_token', str_repeat('a', 64));
    }

    protected function tearDown(): void
    {
        $this->session->clear();
        $this->session->commit();
        foreach (glob($this->sessionPath . '/test_*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->sessionPath)) {
            rmdir($this->sessionPath);
        }
    }

    public function testPreferencesPersistAcrossSessionsAndCanBeToggled(): void
    {
        $app = $this->createApp([
            'csrf_token' => str_repeat('a', 64),
            'language' => 'mg',
        ]);
        $app->expects($this->once())->method('redirect')->with('/preferences');

        (new PreferenceController($app, $this->db, $this->session, $this->config(), new Translator()))->update();

        $saved = $this->db->runQuery(
            'SELECT language, notifications_enabled FROM user_preferences WHERE user_id = ?',
            [7]
        )->fetch(\PDO::FETCH_ASSOC);
        $this->assertSame(['language' => 'mg', 'notifications_enabled' => 0], $saved);

        $otherBrowserSession = $this->newSession();
        $otherBrowserSession->set('auth_user_id', 7);
        $translator = new Translator();
        (new UserPreferenceMiddleware($this->db, $otherBrowserSession, $translator))->before([]);

        $this->assertSame('mg', $translator->language());
        $this->assertSame('Fandraisana', $translator->translate('nav.home'));
        $otherBrowserSession->clear();
        $otherBrowserSession->commit();

        $enableApp = $this->createApp([
            'csrf_token' => str_repeat('a', 64),
            'language' => 'fr',
            'notifications_enabled' => '1',
        ]);
        $enableApp->expects($this->once())->method('redirect')->with('/preferences');

        (new PreferenceController($enableApp, $this->db, $this->session, $this->config(), new Translator()))->update();

        $enabled = $this->db->runQuery(
            'SELECT language, notifications_enabled FROM user_preferences WHERE user_id = ?',
            [7]
        )->fetch(\PDO::FETCH_ASSOC);
        $this->assertSame(['language' => 'fr', 'notifications_enabled' => 1], $enabled);
    }

    public function testInvalidLanguageIsNotSaved(): void
    {
        $app = $this->createApp([
            'csrf_token' => str_repeat('a', 64),
            'language' => 'en',
        ]);
        $app->expects($this->once())->method('render')->with(
            'preferences',
            $this->callback(static function (array $data): bool {
                return strpos((string) $data['error'], 'langue') !== false;
            })
        );
        $app->expects($this->never())->method('redirect');

        (new PreferenceController($app, $this->db, $this->session, $this->config(), new Translator()))->update();

        $this->assertSame(0, (int) $this->db->runQuery('SELECT COUNT(*) FROM user_preferences')->fetchColumn());
    }

    /**
     * @param array<string,string> $postData
     * @return Engine&MockObject
     */
    private function createApp(array $postData): Engine
    {
        $request = new Request([
            'url' => '/preferences',
            'base' => '',
            'method' => 'POST',
            'referrer' => '',
            'ip' => '127.0.0.1',
            'ajax' => false,
            'scheme' => 'https',
            'user_agent' => '',
            'type' => 'application/x-www-form-urlencoded',
            'length' => 0,
            'query' => new Collection([]),
            'data' => new Collection($postData),
            'cookies' => new Collection([]),
            'files' => new Collection([]),
            'secure' => true,
            'accept' => 'text/html',
            'proxy_ip' => '',
            'host' => 'example.test',
            'servername' => 'example.test',
        ]);
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'redirect', 'render'])
            ->getMock();
        $app->method('request')->willReturn($request);

        return $app;
    }

    private function newSession(): Session
    {
        return new Session([
            'test_mode' => true,
            'test_session_id' => bin2hex(random_bytes(16)),
            'save_path' => $this->sessionPath,
            'prefix' => 'test_',
            'auto_commit' => false,
        ]);
    }

    private function config(): Config
    {
        return new Config(['app' => ['base_url' => '/']]);
    }
}
