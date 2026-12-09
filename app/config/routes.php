<?php

/**
 * Application routes.
 *
 * @var \flight\net\Router $router
 * @var \flight\Engine<object> $app
 * @var \App\Utils\Config $config
 */

use App\Controller\AuthController;
use App\Controller\CategoryController;
use App\Controller\ClientPagesController;
use App\Controller\CustomerController;
use App\Middleware\AuthenticatedUserMiddleware;
use App\Middleware\ManagerMiddleware;
use App\Middleware\RequireAdminMiddleware;
use App\Middleware\SecurityHeadersMiddleware;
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
    $router->get('/reservation/@id', [ClientPagesController::class, 'reservation']);
    $router->get('/mes-reservations', [ClientPagesController::class, 'reservations']);
    $router->get('/profil', [ClientPagesController::class, 'profile']);
    $router->get('/historique', [ClientPagesController::class, 'history']);
}, [SecurityHeadersMiddleware::class]);

$router->group('/categories', function (Router $router) {
    $router->get('/new', [CategoryController::class, 'createPage']);
    $router->post('', [CategoryController::class, 'create']);
    $router->get('/@id/edit', [CategoryController::class, 'editPage']);
    $router->post('/@id/edit', [CategoryController::class, 'update']);
    $router->post('/@id/delete', [CategoryController::class, 'delete']);
}, [SecurityHeadersMiddleware::class, ManagerMiddleware::class]);

$router->group('/categories', function (Router $router) {
    $router->get('', [CategoryController::class, 'index']);
    $router->get('/@id', [CategoryController::class, 'show']);
}, [SecurityHeadersMiddleware::class, AuthenticatedUserMiddleware::class]);

$router->group('/customers', function (Router $router) {
    $router->get('', [CustomerController::class, 'index']);
    $router->get('/@id/edit', [CustomerController::class, 'editForm']);
    $router->post('/@id', [CustomerController::class, 'update']);
    $router->post('/@id/delete', [CustomerController::class, 'delete']);
    $router->get('/@id', [CustomerController::class, 'show']);
}, [SecurityHeadersMiddleware::class, RequireAdminMiddleware::class]);
