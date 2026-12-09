<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\ClientPagesController;
use flight\Engine;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ClientPagesControllerTest extends TestCase
{
    public function testHomeAndTripsRenderDemonstrationJourneys(): void
    {
        $app = $this->createApp();
        $app->expects($this->exactly(2))->method('render')->withConsecutive(
            [
                'home',
                $this->callback(static function (array $data): bool {
                    return count($data['trajets']) === 3
                        && $data['trajets'][0]['origin'] === 'Antananarivo';
                }),
            ],
            [
                'trajets',
                $this->callback(static function (array $data): bool {
                    return count($data['trajets']) === 3;
                }),
            ]
        );

        $controller = new ClientPagesController($app);
        $controller->home();
        $controller->trips();
    }

    public function testTripDetailsAndReservationRenderSelectedJourney(): void
    {
        $app = $this->createApp();
        $app->expects($this->exactly(2))->method('render')->withConsecutive(
            [
                'trajet-details',
                $this->callback(static function (array $data): bool {
                    return $data['trajet']['id'] === 2
                        && $data['trajet']['destination'] === 'Fianarantsoa';
                }),
            ],
            [
                'reservation',
                $this->callback(static function (array $data): bool {
                    return $data['trajet']['id'] === 1;
                }),
            ]
        );

        $controller = new ClientPagesController($app);
        $controller->tripDetails('2');
        $controller->reservation(1);
    }

    public function testClientAccountPagesRenderDemonstrationData(): void
    {
        $app = $this->createApp();
        $app->expects($this->exactly(3))->method('render')->withConsecutive(
            [
                'mes-reservations',
                $this->callback(static function (array $data): bool {
                    return $data['reservations'][0]['trajet']['id'] === 1;
                }),
            ],
            [
                'profil',
                $this->callback(static function (array $data): bool {
                    return $data['profil']['email'] === 'client@example.test';
                }),
            ],
            [
                'historique',
                $this->callback(static function (array $data): bool {
                    return $data['reservations'][0]['reference'] === 'DEMO-000';
                }),
            ]
        );

        $controller = new ClientPagesController($app);
        $controller->reservations();
        $controller->profile();
        $controller->history();
    }

    public function testUnknownTripReturnsNotFound(): void
    {
        $app = $this->createApp();
        $app->expects($this->once())->method('halt')->with(404, 'Trajet introuvable.');
        $app->expects($this->never())->method('render');

        (new ClientPagesController($app))->tripDetails('unknown');
    }

    /**
     * @return Engine&MockObject
     */
    private function createApp(): Engine
    {
        return $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['render', 'halt'])
            ->getMock();
    }
}
