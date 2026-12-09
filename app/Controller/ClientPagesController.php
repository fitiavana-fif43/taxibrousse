<?php

declare(strict_types=1);

namespace App\Controller;

use flight\Engine;

class ClientPagesController
{
    /** @var Engine */
    private $app;

    public function __construct(Engine $app)
    {
        $this->app = $app;
    }

    public function home(): void
    {
        $this->app->render('home', [
            'trajets' => $this->demoTrips(),
        ]);
    }

    public function trips(): void
    {
        $this->app->render('trajets', [
            'trajets' => $this->demoTrips(),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function tripDetails($id): void
    {
        $trajet = $this->findTrip($id);
        if ($trajet === null) {
            $this->app->halt(404, 'Trajet introuvable.');
            return;
        }

        $this->app->render('trajet-details', [
            'trajet' => $trajet,
        ]);
    }

    /**
     * @param string|int $id
     */
    public function reservation($id): void
    {
        $trajet = $this->findTrip($id);
        if ($trajet === null) {
            $this->app->halt(404, 'Trajet introuvable.');
            return;
        }

        $this->app->render('reservation', [
            'trajet' => $trajet,
        ]);
    }

    public function reservations(): void
    {
        $trajets = $this->demoTrips();
        $this->app->render('mes-reservations', [
            'reservations' => [
                [
                    'reference' => 'DEMO-001',
                    'statut' => 'Confirmée (exemple)',
                    'places' => 2,
                    'trajet' => $trajets[0],
                ],
            ],
        ]);
    }

    public function profile(): void
    {
        $this->app->render('profil', [
            'profil' => [
                'first_name' => 'Client',
                'last_name' => 'Démo',
                'email' => 'client@example.test',
                'phone' => '',
            ],
        ]);
    }

    public function history(): void
    {
        $this->app->render('historique', [
            'reservations' => [
                [
                    'reference' => 'DEMO-000',
                    'origin' => 'Antananarivo',
                    'destination' => 'Antsirabe',
                    'date' => '2026-11-15',
                    'places' => 1,
                    'statut' => 'Terminée (exemple)',
                ],
            ],
        ]);
    }

    /**
     * @param mixed $id
     * @return array<string,mixed>|null
     */
    private function findTrip($id): ?array
    {
        if (!is_string($id) && !is_int($id)) {
            return null;
        }

        $tripId = filter_var((string) $id, FILTER_VALIDATE_INT);
        if (!is_int($tripId) || $tripId < 1) {
            return null;
        }

        foreach ($this->demoTrips() as $trip) {
            if ($trip['id'] === $tripId) {
                return $trip;
            }
        }

        return null;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function demoTrips(): array
    {
        return [
            [
                'id' => 1,
                'origin' => 'Antananarivo',
                'destination' => 'Toamasina',
                'date' => '2026-12-12',
                'departure_time' => '07:30',
                'arrival_time' => '14:00',
                'duration' => '6 h 30',
                'price' => 45000,
                'seats_available' => 8,
                'operator' => 'Coopérative Démo',
                'vehicle' => 'Minibus (exemple)',
            ],
            [
                'id' => 2,
                'origin' => 'Antananarivo',
                'destination' => 'Fianarantsoa',
                'date' => '2026-12-13',
                'departure_time' => '06:00',
                'arrival_time' => '13:30',
                'duration' => '7 h 30',
                'price' => 55000,
                'seats_available' => 4,
                'operator' => 'Coopérative Démo',
                'vehicle' => 'Minibus (exemple)',
            ],
            [
                'id' => 3,
                'origin' => 'Antananarivo',
                'destination' => 'Mahajanga',
                'date' => '2026-12-14',
                'departure_time' => '05:30',
                'arrival_time' => '16:00',
                'duration' => '10 h 30',
                'price' => 60000,
                'seats_available' => 3,
                'operator' => 'Coopérative Démo',
                'vehicle' => 'Minibus (exemple)',
            ],
        ];
    }
}
