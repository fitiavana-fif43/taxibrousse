<?php

/**
 * Application routes.
 *
 * @var \flight\net\Router $router
 * @var \flight\Engine $app
 * @var \App\Utils\Config $config
 */

use App\Controller\AuthController;
use App\Controller\AdminReservationController;
use App\Controller\AdminTripController;
use App\Controller\CategoryController;
use App\Controller\ClientPagesController;
use App\Controller\CustomerController;
use App\Controller\ProfileController;
use App\Controller\PreferenceController;
use App\Controller\ReservationController;
use App\Controller\TrashController;
use App\Middleware\ClientMiddleware;
use App\Middleware\AuthenticatedUserMiddleware;
use App\Middleware\ManagerMiddleware;
use App\Middleware\RequireAdminMiddleware;
use App\Middleware\SecurityHeadersMiddleware;
use App\Middleware\UserPreferenceMiddleware;
use flight\net\Router;

$router->group('', function (Router $router) {
    $router->get('/', [ClientPagesController::class, 'home']);
    $router->get('/login', [AuthController::class, 'loginPage']);
    $router->post('/login', [AuthController::class, 'login']);
    $router->get('/register', [AuthController::class, 'registerPage']);
    $router->post('/register', [AuthController::class, 'register']);
    $router->post('/logout', [AuthController::class, 'logout']);
    $router->get('/forgot-password', [AuthController::class, 'forgotPasswordPage']);
    $router->post('/forgot-password', [AuthController::class, 'requestPasswordReset']);
    $router->get('/reset-password', [AuthController::class, 'resetPasswordPage']);
    $router->post('/reset-password', [AuthController::class, 'resetPassword']);
    $router->get('/trajets', [ClientPagesController::class, 'trips']);
    $router->get('/trajets/@id', [ClientPagesController::class, 'tripDetails']);
}, [SecurityHeadersMiddleware::class, UserPreferenceMiddleware::class]);

$router->group('', function (Router $router) {
    $router->get('/reservation/@id', [ClientPagesController::class, 'reservation']);
    $router->post('/reservation/@id', [ReservationController::class, 'create']);
    $router->get('/mes-reservations', [ReservationController::class, 'index']);
    $router->get('/historique', [ReservationController::class, 'history']);
}, [SecurityHeadersMiddleware::class, ClientMiddleware::class, UserPreferenceMiddleware::class]);

$router->group('', function (Router $router) {
    $router->get('/profil', [ProfileController::class, 'show']);
    $router->post('/profil', [ProfileController::class, 'update']);
    $router->get('/preferences', [PreferenceController::class, 'show']);
    $router->post('/preferences', [PreferenceController::class, 'update']);
}, [SecurityHeadersMiddleware::class, AuthenticatedUserMiddleware::class, UserPreferenceMiddleware::class]);

$router->group('/admin/trajets', function (Router $router) {
    $router->get('', [AdminTripController::class, 'index']);
    $router->get('/new', [AdminTripController::class, 'createPage']);
    $router->post('', [AdminTripController::class, 'create']);
    $router->get('/@id/edit', [AdminTripController::class, 'editPage']);
    $router->post('/@id/edit', [AdminTripController::class, 'update']);
    $router->post('/@id/delete', [AdminTripController::class, 'delete']);
}, [SecurityHeadersMiddleware::class, RequireAdminMiddleware::class, UserPreferenceMiddleware::class]);

$router->group('/admin/reservations', function (Router $router) {
    $router->get('', [AdminReservationController::class, 'index']);
    $router->post('/@id/confirm', [AdminReservationController::class, 'confirm']);
    $router->post('/@id/delete', [AdminReservationController::class, 'delete']);
}, [SecurityHeadersMiddleware::class, RequireAdminMiddleware::class, UserPreferenceMiddleware::class]);

$router->group('/admin/corbeille', function (Router $router) {
    $router->get('', [TrashController::class, 'index']);
    $router->post('/@type/@id/restaurer', [TrashController::class, 'restore']);
    $router->post('/@type/@id/supprimer-definitivement', [TrashController::class, 'permanentlyDelete']);
}, [SecurityHeadersMiddleware::class, AuthenticatedUserMiddleware::class, UserPreferenceMiddleware::class]);

$router->group('/categories', function (Router $router) {
    $router->get('/new', [CategoryController::class, 'createPage']);
    $router->post('', [CategoryController::class, 'create']);
    $router->get('/@id/edit', [CategoryController::class, 'editPage']);
    $router->post('/@id/edit', [CategoryController::class, 'update']);
    $router->post('/@id/delete', [CategoryController::class, 'delete']);
}, [SecurityHeadersMiddleware::class, ManagerMiddleware::class, UserPreferenceMiddleware::class]);

$router->group('/categories', function (Router $router) {
    $router->get('', [CategoryController::class, 'index']);
    $router->get('/@id', [CategoryController::class, 'show']);
}, [SecurityHeadersMiddleware::class, AuthenticatedUserMiddleware::class, UserPreferenceMiddleware::class]);

$router->group('/customers', function (Router $router) {
    $router->get('', [CustomerController::class, 'index']);
    $router->get('/@id/edit', [CustomerController::class, 'editForm']);
    $router->post('/@id', [CustomerController::class, 'update']);
    $router->post('/@id/delete', [CustomerController::class, 'delete']);
    $router->get('/@id', [CustomerController::class, 'show']);
}, [SecurityHeadersMiddleware::class, RequireAdminMiddleware::class, UserPreferenceMiddleware::class]);
