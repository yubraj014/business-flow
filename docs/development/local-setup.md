# Local development setup

> **Stage:** 3 — Backend and frontend setup · **Works on:** Windows (Docker Desktop + WSL 2), macOS, Linux

Everything runs in Docker, so the only things needed on the computer are **Docker Desktop** and **Git**. PHP, Composer, Node and PostgreSQL all run inside containers, with the same versions for everyone (and for CI later).

---

## 1. Folder structure

```
business-flow/
├── backend/                 Laravel 13 API (created in step 4)
├── frontend/                React + TypeScript + Vite (created in step 6)
├── docker/
│   ├── php/Dockerfile       PHP 8.4-FPM with pdo_pgsql, bcmath, intl, gd, Composer
│   ├── php/php.ini
│   ├── nginx/default.conf   Serves Laravel for every *.localhost subdomain
│   └── postgres/init/       Creates bf_app user, bf_central and bf_testing on first start
├── docs/
├── .github/
├── docker-compose.yml
├── .env.example             Docker Compose settings (copy to .env)
└── README.md
```

Inside `backend/` I'm starting with **Laravel's standard structure**. Business modules (`app/Modules/...`) are added when the first module is built, so the structure decision is made with real code in front of me.

## 2. Services

| Service | Image | What it does | URL on my PC |
|---|---|---|---|
| `postgres` | `postgres:18` | Central DB `bf_central`, test DB `bf_testing`, and one `bf_<acronym>` per business | `localhost:5433` (for a DB client like DBeaver/TablePlus) |
| `backend` | built from `docker/php` | PHP-FPM running Laravel | (behind nginx) |
| `nginx` | `nginx:1.27-alpine` | Web server for the API | `http://acme.localhost:8088`, `http://admin.localhost:8088` |
| `frontend` | `node:24-alpine` | Vite dev server for React | `http://acme.localhost:5173` |
| `mailpit` | `axllent/mailpit` | Catches every email (invoices, invitations) | `http://localhost:8025` |

**Why `*.localhost`?** Each business logs in at its own subdomain (ADR-004). Browsers send `anything.localhost` to your own computer without editing the hosts file, so `acme.localhost` and `kiwi.localhost` work out of the box, and Laravel sees a different domain for each.

**Why the init script installs `citext` and `pg_trgm` in `template1`:** PostgreSQL copies `template1` whenever a new database is created. So every tenant database that Laravel creates during provisioning already has the extensions the schema needs.

**Why `bf_app` has `CREATEDB` but is not a superuser:** Laravel must create a database when a business is registered (ADR-001), but nothing else needs superuser power.

---

## 3. One-time preparation (Windows)

1. Install **Docker Desktop** and make sure it uses the **WSL 2** backend (Settings → General).
2. Open your WSL terminal (e.g. Ubuntu) and clone the repo **inside the Linux file system**, not on `C:` or `D:`:
   ```bash
   cd ~
   git clone https://github.com/<your-username>/business-flow.git
   cd business-flow
   ```
   Files on `/mnt/c` or `/mnt/d` are shared through a slow bridge, so Laravel and Vite would be several times slower and file watching may not work.
3. Open the folder in VS Code with `code .` (uses the WSL extension).
4. Copy the Docker settings and set your own passwords:
   ```bash
   cp .env.example .env
   id -u ; id -g        # put these in UID / GID in .env (usually 1000)
   ```

## 4. Create the Laravel backend

```bash
mkdir -p backend frontend          # create them yourself so they belong to you, not root
docker compose build backend
docker compose run --rm backend composer create-project laravel/laravel .
```

Then edit `backend/.env`:

```dotenv
APP_NAME="Business Flow"
APP_URL=http://localhost:8088

DB_CONNECTION=pgsql
DB_HOST=postgres
DB_PORT=5432
DB_DATABASE=bf_central
DB_USERNAME=bf_app
DB_PASSWORD=<same as DB_PASSWORD in the root .env>

MAIL_MAILER=smtp
MAIL_HOST=mailpit
MAIL_PORT=1025
```

And in `backend/phpunit.xml`, point tests at the test database:

```xml
<env name="DB_CONNECTION" value="pgsql"/>
<env name="DB_DATABASE" value="bf_testing"/>
```

(Remove the `sqlite` / `:memory:` lines if Laravel added them.)

## 5. Start everything and check the backend

Docker runs natively in WSL Ubuntu, so after a Windows or WSL restart start the engine first: `sudo service docker start` (or `sudo systemctl enable docker` once, if systemd is on).

```bash
docker compose up -d postgres backend nginx mailpit
docker compose exec backend php artisan migrate
docker compose exec backend php artisan install:api     # Sanctum + routes/api.php
```

Check:
- `http://acme.localhost:8088/up` shows Laravel's green health page.
- `docker compose exec postgres psql -U bf_app -d bf_central -c '\dt'` lists Laravel's tables.
- `http://localhost:8025` shows the Mailpit inbox.
- The `queue` service runs `php artisan tenants:work`, which processes every active business's own queue. Check it with `docker compose logs queue`.

## 6. Create the React frontend

```bash
docker run --rm -it -v "$PWD/frontend:/app" -w /app -u "$(id -u):$(id -g)" node:24-alpine \
  npm create vite@latest . -- --template react-ts

docker run --rm -it -v "$PWD/frontend:/app" -w /app -u "$(id -u):$(id -g)" node:24-alpine \
  npm install react-router tailwindcss @tailwindcss/vite
```

Replace `frontend/vite.config.ts` with:

```ts
import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'

export default defineConfig({
  plugins: [react(), tailwindcss()],
  server: {
    host: '0.0.0.0',
    port: 5173,
    allowedHosts: ['.localhost'],          // accept acme.localhost, kiwi.localhost, ...
    proxy: {
      // Send API calls to nginx and keep the original Host (acme.localhost),
      // so Laravel knows which business the request is for.
      '/api':     { target: process.env.API_PROXY_TARGET ?? 'http://localhost:8088', changeOrigin: false },
      '/sanctum': { target: process.env.API_PROXY_TARGET ?? 'http://localhost:8088', changeOrigin: false },
    },
  },
})
```

Replace the contents of `frontend/src/index.css` with:

```css
@import "tailwindcss";
```

Start it:

```bash
docker compose up -d frontend
docker compose logs -f frontend     # wait for "ready", then Ctrl+C
```

Check `http://acme.localhost:5173`: the Vite + React page, styled by Tailwind once you add a class.

**Why the proxy?** The browser only ever talks to `acme.localhost:5173`, so API calls are same-origin: no CORS setup is needed. (Login uses Sanctum bearer tokens stored per business.) In production the same idea is done by one web server serving both.

## 7. Everyday commands

| Task | Command |
|---|---|
| Start / stop | `docker compose up -d` / `docker compose down` |
| Artisan | `docker compose exec backend php artisan <command>` |
| Composer | `docker compose exec backend composer <command>` |
| Backend tests | `docker compose exec backend php artisan test` |
| npm | `docker compose exec frontend npm <command>` |
| PostgreSQL shell | `docker compose exec postgres psql -U bf_app -d bf_central` |
| Reset the database volume (deletes all local data) | `docker compose down -v` |

## 8. Commit order for this stage

```bash
git add docker docker-compose.yml .env.example .gitignore docs/development
git commit -m "chore(docker): add Docker environment for PostgreSQL, PHP, nginx, Vite and Mailpit"

git add backend
git commit -m "feat(backend): create Laravel 13 app configured for PostgreSQL"
# after install:api
git add backend
git commit -m "feat(backend): add Sanctum API scaffolding"

git add frontend
git commit -m "feat(frontend): create React + TypeScript app with Vite"
# after Tailwind, React Router and the proxy config
git add frontend
git commit -m "feat(frontend): add Tailwind CSS, React Router and API proxy"

git push
```

Check `git status` before each commit: `backend/.env`, `backend/vendor/` and `frontend/node_modules/` must **not** appear (Laravel's and Vite's own `.gitignore` files exclude them).

## Troubleshooting

| Problem | Fix |
|---|---|
| `Permission denied` writing to `backend/` | The folder was created by Docker as root. `sudo chown -R $(id -u):$(id -g) backend frontend`. |
| Port already in use (5433, 8088, 5173) | Change the port in the root `.env`. |
| `SQLSTATE[08006] could not connect` | Postgres isn't ready yet, or `DB_HOST` isn't `postgres`. Run `docker compose ps`. |
| Changed the init script but nothing happened | It only runs on a brand-new volume: `docker compose down -v`, then `up` again. |
| `acme.localhost` doesn't open | Use Chrome, Edge or Firefox (they resolve `*.localhost`). For command-line tools use `curl -H "Host: acme.localhost" http://localhost:8088/up`. |
| Vite doesn't reload on save | The repo is on `/mnt/c` or `/mnt/d`. Move it into the WSL home folder (step 3). |
