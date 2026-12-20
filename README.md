# Bushcraft Tools

Web Programming university project: a bushcraft gear catalog with user reviews, favorites, and camp-weather recommendations.

Milestone 2 delivers the MySQL schema (five entities, primary and foreign keys, sample data) and a PDO DAO layer with REST CRUD.

## Technology stack

- **Frontend:** vanilla HTML5, CSS, JavaScript (hash-based SPA), Bootstrap 5
- **Backend:** PHP 8.x, FlightPHP, MySQL via PDO, JWT bearer authentication
- **External API:** [OpenWeather](https://openweathermap.org/api) for weather and camp recommendations

## Folder structure

```
backend/
  config/       secrets in config.php (gitignored); template in config.example.php
  dao/          PDO data access (BaseDao + one class per entity)
  sql/          MySQL schema and sample data dump
  lib/          vendored FlightPHP (used if Composer is unavailable)
  routes/       REST CRUD endpoints
  services/     business logic and OpenWeather client
  middleware/   JWT, access checks, logging and errors
  logs/         runtime logs (gitignored except .gitkeep)
frontend/         static SPA
  css/          theme
  js/           view router
  views/        HTML templates loaded without full page reload
  static/       images and other assets
docs/             AI log and ERD
```

## SPA pages

| Route | View | Purpose |
| --- | --- | --- |
| `#/login` | Login / Register | Sign in and register |
| `#/dashboard` | Home | App overview |
| `#/catalog` | Tools catalog | Entity list (axes, knives, firesteels, …) |
| `#/details/{id}` | Tool details / review | Entity detail + review form |
| `#/profile` | Profile | Name, email, role, change password |
| `#/weather` | Weather & camp tips | Current conditions and camp tips |
| `#/admin` | Administration | Admin tools, categories, accounts and reviews |

Navigation never reloads `index.html`; `frontend/js/app.js` fetches the matching view into `#view-root`.

## Roles

- **user** — register, log in, browse tools, write reviews, save favorites, view own profile
- **admin** — manage tools, categories and accounts, and moderate reviews

## Database

Milestone 4 adds the auth_sessions table for JWT expiry and revocation.

See `docs/erd.png`, `docs/erd.dbml`, and the importable dump `backend/sql/bushcraft_tools.sql`.

| Entity | Table | Primary key | Foreign keys |
| --- | --- | --- | --- |
| User | `users` | `id` | — |
| Category | `categories` | `id` | — |
| Tool | `tools` | `id` | `category_id` → `categories.id` |
| Review | `reviews` | `id` | `user_id` → `users.id`, `tool_id` → `tools.id` |
| Favorite | `favorites` | `id` | `user_id` → `users.id`, `tool_id` → `tools.id` |

Columns:

1. **users** — `id`, `email` (unique), `password_hash`, `display_name`, `role` (`user` \| `admin`), `created_at`
2. **categories** — `id`, `name`, `slug` (unique)
3. **tools** — `id`, `category_id`, `name`, `brand`, `description`, `price`, `stock`
4. **reviews** — `id`, `user_id`, `tool_id`, `rating` (1–5), `comment`, `created_at`; unique `(user_id, tool_id)`
5. **favorites** — `id`, `user_id`, `tool_id`, `created_at`; unique `(user_id, tool_id)`

### Relationships

- Category **1 : N** Tool
- User **1 : N** Review
- Tool **1 : N** Review
- User **N : M** Tool through Favorite

### Sample accounts (in the SQL dump)

| Email | Password | Role |
| --- | --- | --- |
| `admin@bushcraft.local` | `Admin123!` | admin |
| `mara@bushcraft.local` | `User123!` | user |
| `jonas@bushcraft.local` | `User123!` | user |

## DAO layer

`App\Dao\BaseDao` holds reusable **getAll / getById / insert / update / delete** methods. Every query uses PDO prepared statements. Column names are limited to a per-entity whitelist so identifiers cannot come from request input.

Entity classes: `UserDao`, `CategoryDao`, `ToolDao`, `ReviewDao`, `FavoriteDao`.

`Database` reads host, port, name, user, and password from `backend/config/config.php` (not committed). Copy `config.example.php` to `config.php` locally.

`UserDao` hashes `password` with `password_hash()` and never returns `password_hash` in JSON.

## Milestone 4 on Wampserver

Open [Bushcraft Tools](http://localhost/bushcraft-tools-m4/frontend/) with Apache and MySQL running in Wampserver. The junction at `C:/wamp64/www/bushcraft-tools-m4` serves the Git checkout. The [tools endpoint](http://localhost/bushcraft-tools-m4/backend/tools) and [Swagger UI](http://localhost/bushcraft-tools-m4/backend/swagger/) use the same installation.

For a new checkout, copy `backend/config/config.example.php` to `backend/config/config.php`, enter the local credentials for `bushcraft_tools` on port `3306`, and set a random JWT secret of at least 32 bytes. Connect a MySQL client to the existing database and apply these migrations from the repository root:

```text
source backend/sql/milestone-4.sql
source backend/sql/catalog-editorial.sql
```

The first migration adds revocable sessions. The second updates the original descriptions where they still match the seed values and corrects two brands. Reserve the base SQL dump for a fresh installation because it recreates the sample tables.

| Access | Operations |
| --- | --- |
| Public | Read tools, categories, reviews and weather. Register and sign in. |
| Member | Update your profile, manage saved gear and write, edit or delete your own reviews. |
| Administrator | Manage tools, categories and accounts and remove reviews. |

Sign-in returns an HS256 JWT. Send it in the `Authorization: Bearer <token>` header. The SPA holds it in session storage. Logout revokes the current session. Request status and timing go to `backend/logs/info.log` and failures go to `backend/logs/error.log`.

Weather uses Open-Meteo when the OpenWeather key is unset. To use OpenWeather, set `openweather.api_key` in the local config. Try `Sarajevo,BA` on the Weather page.

## Run locally

After setting up MySQL and `backend/config/config.php`, run this from the repository root:

```bash
php -S localhost:8080 serve.php
```

Open `http://localhost:8080/frontend/`. The API is available at `http://localhost:8080/backend/`, with Swagger UI at `http://localhost:8080/backend/swagger/`.

### Editorial sources

- [Gransfors Bruk forest axes](https://www.gransforsbruk.com/en/c/shop/forest-axes)
- [Fallkniven S1 catalog](https://fallkniven.se/wp-content/uploads/2019/12/fallkniven_2020_knivkatalog_comp.pdf)
- [Morakniv Companion HeavyDuty](https://www.morakniv.com/en-eu/products/companion-heavyduty-c)
- [Light My Fire FireSteel Scout](https://lightmyfire.com/products/swedish-firesteel-scout-2in1)
- [Pathfinder tinder box](https://www.selfrelianceoutfitters.com/products/1700-brass-tinder-box)
- [Warbonnet Superfly](https://www.warbonnetoutdoors.com/product/superfly/)
- [Snugpak Bivvi Bag](https://snugpak.com/collections/sleeping-activity-bushcraft-survival/products/bivvi-bag-wgte)


## Milestone 1 deliverables

- Project structure and `.gitignore`
- Static SPA with consistent bushcraft theme and responsive Bootstrap layout
- Draft ERD (`docs/erd.png`)
- README draft
- AI usage log (`docs/AI_LOG.md`)

## Milestone 2 deliverables

- MySQL dump with five entities and sample data: `backend/sql/bushcraft_tools.sql`
- Documented schema / ERD (`docs/erd.png`, `docs/erd.dbml`)
- `BaseDao` plus DAO classes for all five entities
- REST CRUD (GET, POST, PUT, PATCH, DELETE) using prepared statements
- Credentials loaded from `config.php`; `config.example.php` is what is committed


## Milestone 3 deliverables

- Entity services validate data before calling the existing DAOs. Database uniqueness and
  foreign-key errors become JSON 400 responses.
- FlightPHP exposes list, create, get by ID, replace, patch and delete routes for users,
  categories, tools, reviews and favorites.
- [OpenAPI specification](backend/openapi.json) and the Swagger UI paths above.
- OpenWeather endpoint and connected weather view with current conditions and camp tips.
