# Flight PHP Skeleton

Official starter for [Flight PHP](https://docs.flightphp.com) — a fast, simple, extensible micro-framework.

This repository is what you get from:

```bash
composer create-project flightphp/skeleton cool-project-name
```

It is built so **you can write every line yourself**, following one clear application pattern, and so **AI coding tools succeed** when you choose to use them. Same codebase either way.

---

## Who this is for

| You… | Start here |
|------|------------|
| Want to code the app yourself | [Quick start](#quick-start) → [How you work day to day](#how-you-work-day-to-day) → [Flight docs ↔ this skeleton](#flight-docs--this-skeleton) |
| Use any AI coding agent | Same as above, then [AI-assisted development](#ai-assisted-development), root **`AGENTS.md`**, and **`SECURITY.md`** |
| Are comparing to older Flight demos | [Flight docs ↔ this skeleton](#flight-docs--this-skeleton) |

Flight’s **framework APIs** live in the docs and in `vendor/flightphp/core`. This skeleton’s job is a **default application layout** (folders, DI, config, views, models) so you are not inventing structure on day one.

---

## Requirements

- PHP 8.1+ recommended (app code stays careful about syntax; some deps such as Runway 1.x need 8.2+)
- Composer
- `ext-json`, `ext-pdo` (`pdo_sqlite` for the default database)
- `pdo_mysql` when connecting to the shared MySQL database

---

## Create a project

```bash
composer create-project flightphp/skeleton cool-project-name
cd cool-project-name
```

That step copies `config_sample.php` → `config.php`, `.env.example` → `.env` (when present), creates cache/log dirs, and writes `.runway-config.json` if needed.

---

## Quick start

```bash
# If needed, create local config files from the samples
cp app/config/config_sample.php app/config/config.php
cp .env.example .env

# Configure the database, and set AUTH_FROM_EMAIL / AUTH_PUBLIC_URL for reset emails
php runway migrate
# → creates the application tables and applies pending migrations

# Ensure PHP mail delivery is available, then start the app
composer start
# → http://localhost:8000 (accueil client)
```

### Base locale de démonstration

Chaque développeur a sa propre base `database.sqlite`, qui n'est pas partagée par Git.
Pour obtenir les mêmes comptes, trajets et réservations fictifs sur une nouvelle copie du projet, créez une base locale vierge et chargez les scripts suivants au lieu de lancer `php runway migrate` :

```bash
sqlite3 database.sqlite < database/schemas.sql
sqlite3 database.sqlite < database/seed.sql
```

Cette procédure est réservée à une base vierge; ne l'exécutez pas sur une base contenant des données à conserver. Elle fournit le même jeu de démonstration, mais les changements effectués ensuite sur un ordinateur ne sont pas synchronisés avec l'autre. N'ajoutez jamais de vraies données clients à `database/seed.sql` ni au dépôt.

### Gestion des clients

Les clients sont des comptes de la table `users` avec le rôle `client`; l’inscription publique crée ces comptes avec un mot de passe haché. Seuls les comptes `admin` peuvent consulter, rechercher, modifier ou mettre les clients à la corbeille depuis `/customers`. Les modifications et suppressions sont protégées par CSRF; la suppression se fait par POST.

Pour attribuer le rôle administrateur à un compte de confiance déjà inscrit, exécutez une fois cette requête dans la console SQL de la base en remplaçant l’adresse par celle du compte voulu :

```bash
UPDATE users SET role = 'admin' WHERE email = 'admin@example.test';
```

Le compte doit se déconnecter puis se reconnecter. Les routes d’administration vérifient le rôle en base. Aucun mot de passe administrateur de démonstration n’est créé.

Les scripts `database/schemas.sql` et `database/seed.sql` servent à reconstruire une base de démonstration ; ils ne remplacent pas les migrations pour mettre à jour une base existante.

### Base commune pour le binôme

Pour que les deux membres voient les mêmes trajets, comptes et réservations, configurez une base MySQL hébergée. Dans le fichier `.env` **privé de chaque membre**, utilisez les mêmes valeurs `DB_DRIVER=mysql`, `DB_HOST`, `DB_DATABASE`, `DB_USERNAME` et `DB_PASSWORD`. Si le fournisseur remet un certificat CA, configurez aussi son chemin local dans `DB_SSL_CA`. Ne mettez jamais les identifiants de connexion dans Git. Créez la base chez le fournisseur, puis lancez `php runway migrate` une seule fois après avoir configuré l’accès. Réglez `APP_TIMEZONE` sur le fuseau horaire des départs.

Les trajets sont saisis depuis `/admin/trajets` par un compte dont le rôle est `admin`. Les clients inscrits peuvent demander une réservation d’une ou plusieurs places; la disponibilité est vérifiée et les places sont bloquées pendant l’attente. Un administrateur confirme ensuite la demande depuis `/admin/reservations`. Les réservations et profils sont associés au compte connecté.

Les préférences du compte (`/preferences`) enregistrent la langue (français ou malagasy) et l’activation des notifications dans `user_preferences`. Elles sont associées à l’identifiant du compte et restent donc disponibles après déconnexion et depuis un autre navigateur. Le projet ne configure pas encore d’envoi de notifications par e-mail ou par push.

### Corbeille et restauration

Les suppressions de réservations, trajets, clients et catégories sont conservées dans la base avec une date de mise à la corbeille. Un administrateur peut consulter, restaurer ou supprimer définitivement ces éléments depuis `/admin/corbeille`; un gestionnaire peut consulter et restaurer uniquement les catégories. Les restaurations et suppressions définitives sont inscrites dans le journal affiché à l’administrateur. Une réservation n’est restaurée que si son client et son trajet sont actifs et si les places sont disponibles; aucun élément lié n’est restauré automatiquement. La suppression définitive d’un trajet, client ou catégorie est refusée tant que des réservations, trajets créés ou produits dépendants existent. Appliquez les migrations avec `php runway migrate` avant d’utiliser cette fonctionnalité sur une base existante.

SQLite reste le choix local par défaut. Il n’est pas synchronisé entre ordinateurs; ne versionnez ni `database.sqlite` ni de vraies données clients. Pour des données réelles, utilisez un fournisseur de base qui protège l’accès réseau et prenez des sauvegardes.

### Espace client

L’accueil (`/`), les trajets (`/trajets`, `/trajets/{id}`), la réservation (`/reservation/{id}`), les réservations (`/mes-reservations`), le profil (`/profil`) et l’historique (`/historique`) utilisent les données enregistrées en base. La connexion et l’inscription sont disponibles via `/login` et `/register`.

### Docker

```bash
docker compose up -d
# → http://localhost:8080
```

### Vagrant

```bash
vagrant up
# → http://localhost:8000
```

---

## Project structure

```
project-root/
├── README.md             # You are here (humans first)
├── AGENTS.md             # Root AI instructions (source of truth)
├── SECURITY.md           # Security policy (secrets, headers, reporting)
├── .env.example          # Documented env overlays (secrets / deploy)
├── public/index.php      # Web entry only
├── database/             # SQLite schema and demonstration seed
├── app/
│   ├── config/           # bootstrap, routes, services + AGENTS.md
│   ├── Utils/            # Config, Env, DatabaseFactory + AGENTS.md
│   ├── Controller/       # App\Controller\* + AGENTS.md
│   ├── Middleware/       # App\Middleware\* + AGENTS.md
│   ├── Model/            # App\Model\* + AGENTS.md
│   ├── commands/         # Runway CLI + AGENTS.md
│   ├── views/            # Twig + AGENTS.md
│   ├── cache/
│   └── log/
├── migrations/           # SQL + AGENTS.md
└── tests/                # PHPUnit + AGENTS.md
```

Namespaces are **`App\…`** (PascalCase folders: `Controller`, not `controllers`). Framework code stays **`flight\…`**.

---

## How you work day to day

You do not need an AI tool. The loop is:

1. **Route** — add a line in `app/config/routes.php`
2. **Controller** — class under `app/Controller/` with constructor injection
3. **View or JSON** — Twig under `app/views/`, or `$this->app->json(...)`
4. **Database (optional)** — migration in `migrations/`, model under `app/Model/`, inject `SimplePdo`

### Minimal controller

```php
namespace App\Controller;

use flight\Engine;

class HelloController
{
    private $app;

    public function __construct(Engine $app)
    {
        $this->app = $app;
    }

    public function index(): void
    {
        $this->app->render('welcome', [
            'message' => 'Hello from a controller',
        ]);
    }
}
```

```php
// app/config/routes.php
$router->get('/hello', [HelloController::class, 'index']);
```

Dice builds the controller and injects the **same** `Engine` instance used at boot (see `app/config/services.php`). That matches Flight’s dependency-injection and unit-testing guidance: prefer `$app` / injected services over the static `Flight::` facade in application classes.

### Configuration

Three layers:

1. **`.env`** — secrets and deploy overrides (`DB_PASSWORD`, `APP_ENV`, Docker)
2. **`app/config/config.php`** — structured **literal** defaults (safe for `runway config:set`)
3. **Bootstrap merge** — mapped env keys win when set (`App\Utils\Config::mergeEnv`)

| Task | Where |
|------|--------|
| Local defaults / non-secret flags | `config.php` or `php runway config:set …` |
| Secrets / production | `.env` (gitignored) |
| Read file config | `php runway config:get` |

Do **not** put `$_ENV[...]` expressions inside `config.php`. Runway rewrites that file as static PHP and would bake resolved values (including secrets) into the file.

Full env→config map: **`AGENTS.md`**.

### Useful commands

| Command | Purpose |
|---------|---------|
| `composer start` | PHP built-in server on port 8000 |
| `composer test` | PHPUnit |
| `composer analyse` | PHPStan level 8 |
| `composer check` | PHPUnit + PHPStan |
| `php runway migrate` | Apply migrations for active driver (`.sql` / `.mysql.sql`) |
| `php runway --help` | List CLI commands |
| `php runway config:get` / `config:set` | File config helpers |

Only rely on commands that actually appear in `php runway --help` for your install.

---

## Stack (this skeleton’s defaults)

| Concern | Choice | Why this default |
|---------|--------|------------------|
| Framework | [flightphp/core](https://docs.flightphp.com) (`Engine`, `SimplePdo`) | Long-term Flight APIs |
| DI | [Dice](https://docs.flightphp.com/en/v3/learn/dependency-injection-container) + Engine substitutions | Testable controllers; official DI pattern |
| Views | [Twig](https://twig.symfony.com/) | Wide ecosystem; `$app->render()` is mapped to Twig |
| Models | [ActiveRecord](https://docs.flightphp.com/awesome-plugins/active-record) | One model story |
| DB connection | [`SimplePdo`](https://docs.flightphp.com/en/v3/learn/simple-pdo) | Preferred over deprecated PdoWrapper |
| Sessions | [flightphp/session](https://docs.flightphp.com/awesome-plugins/session) | Injectable; avoid raw `$_SESSION` |
| CLI | [Runway](https://docs.flightphp.com/awesome-plugins/runway) | Migrations + scaffolding host |
| Debugger | Tracy (+ tracy-extensions in dev) | Error UX in development |

These are **deliberate product defaults for the official starter**, not the only way to use Flight. A micro app can still be a single file and `Flight::route()` — that path is documented in core docs / zip installs, not duplicated here.

---

## Flight docs ↔ this skeleton

Docs teach the **framework**. The skeleton fixes an **application shape** so copy-paste from tutorials does not fight the tree. When they differ, **prefer this repository’s layout for code you add under `app/`**, and use docs for method names, options, and plugins.

| Topic | Docs often show | This skeleton expects |
|-------|-----------------|------------------------|
| Entry / demo style | `Flight::route(...)`, sometimes one-file | `public/index.php` → bootstrap → `routes.php` + controllers |
| App handle | `Flight::…` static facade | Inject `flight\Engine $app` in controllers/middleware; bootstrap may still call `Flight::app()` |
| Controllers | Various namespaces / ad hoc classes | `App\Controller\…` → `app/Controller/` |
| Routing file | Inline in index or mixed | All HTTP routes in `app/config/routes.php` |
| Views | Built-in PHP views, Latte examples, etc. | **Twig only** under `app/views/`; `$app->render('name', $data)` |
| Database helper | Older **PdoWrapper** examples still around | **`SimplePdo`** (PdoWrapper is deprecated as of core 3.18) |
| Models | Raw SQL, or ActiveRecord in plugin docs | ActiveRecord under `App\Model\`; connection is SimplePdo |
| Config | Arrays, env snippets, register() | Literal `config.php` + `.env` overlay; inject `App\Utils\Config` |
| DI | Optional / several containers | Dice wired in `services.php` with **Engine substitutions** |
| Testing | Construct controller with `new Engine()` + mocks | Same idea; see `tests/Unit/` and the [unit testing guide](https://docs.flightphp.com/en/v3/guides/unit-testing) |

**Reading docs without fighting the skeleton**

1. Learn the API from docs (`request()`, `json()`, `route` patterns, middleware `before`, ActiveRecord methods, SimplePdo helpers).
2. Place new code in this tree (`Controller`, `Middleware`, `Model`, `views`, `routes.php`, `services.php`).
3. Prefer constructor injection over new static `Flight::` calls inside app classes.
4. If a doc example uses `Flight::db()` or `Flight::render()`, the equivalent here is usually injected `SimplePdo` / `$this->app->render()` (render is already mapped to Twig).

**Where docs and skeleton already agree**

Flight’s own [unit testing guide](https://docs.flightphp.com/en/v3/guides/unit-testing) steers away from `Flight::` globals toward `Engine` injection and DI — the same stance this skeleton takes for `app/` code. Short facade examples in learn pages remain valid for quick experiments; they are not the house style for this starter.

**Docs site updates**

Install / structure pages on docs.flightphp.com should stay in sync with this README (especially `App\` namespaces and Twig/SimplePdo defaults) whenever the skeleton ships a breaking layout change. Until then, **this README is the source of truth for create-project layout**.

---

## AI-assisted development (optional)

Nothing in the runtime requires an AI tool. There is **no create-project question** about which assistant you use.

This repo standardizes on the open **`AGENTS.md`** convention only (no separate Copilot / Cursor / Gemini / Windsurf rule files):

| File | Role |
|------|------|
| **[AGENTS.md](AGENTS.md)** | Root rules + **routing table** to scoped files |
| **`app/**/AGENTS.md`**, **`migrations/AGENTS.md`**, **`tests/AGENTS.md`** | Light, area-specific tips (controllers, Twig, Runway, …) loaded when working in that tree |
| **[SECURITY.md](SECURITY.md)** | Secrets, headers, XSS/SQL, reporting — keep security deliberate and separate |

If you use an AI assistant:

1. Point it at root **`AGENTS.md`** (and let it follow links to scoped files when editing those folders).
2. Prefer [docs.flightphp.com](https://docs.flightphp.com) and MCP `https://mcp.flightphp.com/mcp`.
3. Verify APIs under `vendor/flightphp/core` — do not invent Flight methods.
4. **Project AGENTS / SECURITY win** over generic training data.
5. After application-code changes: add/update unit tests and run **`composer check`** (PHPUnit + PHPStan level 8).

Hand-written and AI-generated code should look the same: one controller style, one config path, one view layer.

---

## First customization checklist

1. Add a route in `app/config/routes.php`
2. Add `app/Controller/YourController.php` (constructor injection)
3. Add a Twig template under `app/views/` **or** return JSON from the controller
4. For DB: SQL file in `migrations/` (`.sql` for SQLite, `.mysql.sql` for MySQL), `php runway migrate`, model in `app/Model/`, inject `SimplePdo`
5. After code changes: add/update tests, then run `composer check` (PHPUnit + PHPStan level 8)

---

## License

MIT — see [LICENSE](LICENSE).
