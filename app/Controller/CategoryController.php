<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Category;
use App\Model\Product;
use App\Utils\Config;
use App\Utils\CsrfToken;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use PDOException;

class CategoryController
{
    /** @var Engine */
    private $app;

    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /** @var Config */
    private $config;

    public function __construct(Engine $app, SimplePdo $db, Session $session, Config $config)
    {
        $this->app = $app;
        $this->db = $db;
        $this->session = $session;
        $this->config = $config;
    }

    public function index(): void
    {
        $this->renderIndex($this->queryValue('q'));
    }

    /**
     * @param string|int $id
     */
    public function show($id): void
    {
        $category = $this->findCategory($id);
        if ($category === null) {
            return;
        }

        $this->app->render('categories/show', [
            'category' => $category,
            'csrf_token' => CsrfToken::ensure($this->session),
            'is_manager' => $this->isManager(),
        ]);
    }

    public function createPage(): void
    {
        $this->renderForm('create', '');
    }

    /**
     * @param string|int $id
     */
    public function editPage($id): void
    {
        $category = $this->findCategory($id);
        if ($category === null) {
            return;
        }

        $this->renderForm('edit', (string) $category->name, null, (int) $category->id);
    }

    public function create(): void
    {
        $name = $this->postValue('name');
        if (!CsrfToken::isValid($this->session, $this->postValue('csrf_token'))) {
            $this->renderForm('create', $name, 'Votre session a expiré. Veuillez réessayer.');
            return;
        }

        $error = $this->validateName($name);
        if ($error !== null) {
            $this->renderForm('create', $name, $error);
            return;
        }

        if ($this->hasDuplicateName($name)) {
            $this->renderForm('create', $name, 'Une catégorie portant ce nom existe déjà.');
            return;
        }

        $category = new Category($this->db);
        try {
            $category->copyFrom(['name' => $name])->insert();
        } catch (PDOException $exception) {
            if (!$this->isUniqueNameViolation($exception)) {
                throw $exception;
            }

            $this->renderForm('create', $name, 'Une catégorie portant ce nom existe déjà.');
            return;
        }

        $this->redirectWithNotice('Catégorie créée.');
    }

    /**
     * @param string|int $id
     */
    public function update($id): void
    {
        $category = $this->findCategory($id);
        if ($category === null) {
            return;
        }

        $name = $this->postValue('name');
        if (!CsrfToken::isValid($this->session, $this->postValue('csrf_token'))) {
            $this->renderForm('edit', $name, 'Votre session a expiré. Veuillez réessayer.', (int) $category->id);
            return;
        }

        $error = $this->validateName($name);
        if ($error !== null) {
            $this->renderForm('edit', $name, $error, (int) $category->id);
            return;
        }

        if ($this->hasDuplicateName($name, (int) $category->id)) {
            $this->renderForm('edit', $name, 'Une catégorie portant ce nom existe déjà.', (int) $category->id);
            return;
        }

        try {
            $category->copyFrom(['name' => $name])->update();
        } catch (PDOException $exception) {
            if (!$this->isUniqueNameViolation($exception)) {
                throw $exception;
            }

            $this->renderForm('edit', $name, 'Une catégorie portant ce nom existe déjà.', (int) $category->id);
            return;
        }

        $this->redirectWithNotice('Catégorie modifiée.');
    }

    /**
     * @param string|int $id
     */
    public function delete($id): void
    {
        $category = $this->findCategory($id);
        if ($category === null) {
            return;
        }

        if (!CsrfToken::isValid($this->session, $this->postValue('csrf_token'))) {
            $this->renderIndex('', 'Votre session a expiré. Veuillez réessayer.');
            return;
        }

        if ((new Product($this->db))->eq('category_id', (int) $category->id)->exists()) {
            $this->renderIndex('', 'Cette catégorie ne peut pas être supprimée car elle contient des produits.');
            return;
        }

        try {
            $category->deleted_at = gmdate('Y-m-d H:i:s');
            $category->update();
        } catch (PDOException $exception) {
            if (!$this->isForeignKeyViolation($exception)) {
                throw $exception;
            }

            $this->renderIndex('', 'Cette catégorie ne peut pas être supprimée car elle contient des produits.');
            return;
        }

        $this->redirectWithNotice('Catégorie supprimée.');
    }

    private function renderIndex(string $search, ?string $error = null): void
    {
        $notice = $this->session->get('category_notice');
        $this->session->delete('category_notice');

        $this->app->render('categories/index', [
            'categories' => (new Category($this->db))->search($search),
            'search' => $search,
            'error' => $error,
            'notice' => is_string($notice) ? $notice : null,
            'csrf_token' => CsrfToken::ensure($this->session),
            'is_manager' => $this->isManager(),
        ]);
    }

    private function renderForm(string $mode, string $name, ?string $error = null, ?int $id = null): void
    {
        $action = $mode === 'create'
            ? $this->config->baseUrl() . 'categories'
            : $this->config->baseUrl() . 'categories/' . $id . '/edit';

        $this->app->render('categories/form', [
            'mode' => $mode,
            'name' => $name,
            'error' => $error,
            'action' => $action,
            'csrf_token' => CsrfToken::ensure($this->session),
        ]);
    }

    /**
     * @param string|int $id
     */
    private function findCategory($id): ?Category
    {
        $categoryId = $this->positiveId($id);
        if ($categoryId === null) {
            $this->app->halt(404, 'Catégorie introuvable.');
            return null;
        }

        $category = new Category($this->db);
        $category->isNull('deleted_at')->find($categoryId);
        if (!$category->isHydrated()) {
            $this->app->halt(404, 'Catégorie introuvable.');
            return null;
        }

        return $category;
    }

    /**
     * @param string|int $id
     */
    private function positiveId($id): ?int
    {
        if (!is_string($id) && !is_int($id)) {
            return null;
        }

        $value = filter_var((string) $id, FILTER_VALIDATE_INT);
        return is_int($value) && $value > 0 ? $value : null;
    }

    private function validateName(string $name): ?string
    {
        if ($name === '') {
            return 'Le nom de la catégorie est obligatoire.';
        }

        return null;
    }

    private function hasDuplicateName(string $name, ?int $exceptId = null): bool
    {
        $category = new Category($this->db);
        $category->eq('name', $name)->isNull('deleted_at')->find();
        return $category->isHydrated() && (int) $category->id !== $exceptId;
    }

    private function isManager(): bool
    {
        return $this->session->get('auth_role') === 'manager';
    }

    private function isUniqueNameViolation(PDOException $exception): bool
    {
        $errorInfo = $exception->errorInfo;
        if (is_array($errorInfo) && isset($errorInfo[1]) && (int) $errorInfo[1] === 1062) {
            return true;
        }

        return strpos($exception->getMessage(), 'UNIQUE constraint failed: categories.name') !== false;
    }

    private function isForeignKeyViolation(PDOException $exception): bool
    {
        $errorInfo = $exception->errorInfo;
        if (is_array($errorInfo) && isset($errorInfo[1]) && (int) $errorInfo[1] === 1451) {
            return true;
        }

        return strpos($exception->getMessage(), 'FOREIGN KEY constraint failed') !== false;
    }

    private function redirectWithNotice(string $notice): void
    {
        $this->session->set('category_notice', $notice);
        $this->app->redirect($this->config->baseUrl() . 'categories');
    }

    private function queryValue(string $key): string
    {
        $query = $this->app->request()->query->getData();
        $value = $query[$key] ?? '';
        return is_string($value) ? trim($value) : '';
    }

    private function postValue(string $key): string
    {
        $data = $this->app->request()->data->getData();
        $value = $data[$key] ?? '';
        return is_string($value) ? trim($value) : '';
    }
}
