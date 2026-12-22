# Handoff: run ERP-TD on a new Windows machine without Docker

You are a new Claude Code session. The user wants the ERP-TD project running on this machine in a browser at http://localhost:8000, **without Docker**, so they can demo it at their internship defence. This file has everything you need. Follow it in order and check each step before going on.

## What the project is

- **ERP-TD** is a Laravel 12 app (PHP) with an Inertia 2 + Vue 3 (TypeScript) frontend and a PostgreSQL database.
- It is the user's internship project: an ERP whose **Item module** has a quality checker, a review/approval workflow and a price-change gate.
- **Repo:** https://github.com/srwrrr/ERP-TD.git (branch `main`). The repo is complete and up to date. `vendor/`, `node_modules/`, `.env` and the built frontend are not in git, so they must be created here.
- **The project normally runs in Docker.** On this machine, run it natively instead. The only setting that differs is the database host: `.env.example` says `DB_HOST=db` (the Docker service name), and here it must be `127.0.0.1`.
- **The demo data comes from seeders.** It is not a database dump. `php artisan migrate:fresh --seed` builds it from scratch.

## Rules for this session

1. **Ask the user before installing any software.** Name what you will install and where it comes from. Let the user type any passwords themselves, such as the PostgreSQL superuser password.
2. **Do not change application code, migrations or seeders to make setup work.** If something fails in the code, stop and tell the user. Changing `.env` is fine.
3. **Do not commit or push anything.**
4. **Do not repeat demo passwords in chat.** They are in `README.md`; point the user there.
5. **Treat the data as synthetic demo data.** Don't connect the app to any real company system.

## Step 1: check what is already installed

```powershell
php -v; composer -V; node -v; npm -v; git --version; psql --version
Get-Service *postgres*
netstat -ano | findstr ":5432 :8000"
```

What's needed:

| Tool | Version | Notes |
|---|---|---|
| PHP | 8.2 or newer (8.4 preferred) | Needs these extensions: `pdo_pgsql`, `pgsql`, `mbstring`, `openssl`, `fileinfo`, `intl`, `gd`, `zip`, `curl` |
| Composer | 2.x | |
| Node.js | 20 or 22 LTS | Docker uses Node 22 |
| PostgreSQL | 17 (16 or 18 also work) | Must be running on port 5432 |
| Git | any | |

If PostgreSQL is already running on 5432, use it; don't install a second copy.

## Step 2: install whatever is missing (ask first)

Choose one option for PHP and Composer:

- **Option A (easiest for the user): Laravel Herd** from https://herd.laravel.com. It installs PHP and Composer together. The user runs the installer. Afterwards, open a **new** terminal so PATH updates.
- **Option B: winget.**
  ```powershell
  winget install --id PHP.PHP.NTS.8.4 -e
  ```
  The PHP zip has no `php.ini`. Find the PHP folder with `(Get-Command php).Source`. Copy `php.ini-development` to `php.ini`, set `extension_dir = "ext"`, and uncomment these lines:
  ```
  extension=curl
  extension=fileinfo
  extension=gd
  extension=intl
  extension=mbstring
  extension=openssl
  extension=pdo_pgsql
  extension=pgsql
  extension=zip
  ```
  Then install Composer with `winget install --id Composer.Composer -e`, or with the installer from https://getcomposer.org.

Other tools:

```powershell
winget install --id OpenJS.NodeJS.LTS -e
winget install --id Git.Git -e
```

PostgreSQL: use the EDB installer from https://www.postgresql.org/download/windows/, or `winget search PostgreSQL` and install version 17. The user sets the `postgres` superuser password during install. Add `C:\Program Files\PostgreSQL\17\bin` to PATH, or call `psql.exe` by full path.

**Check:** `php -m` must list `pdo_pgsql` and `pgsql`. Open a fresh terminal after any install.

## Step 3: create the database and user

Run as the `postgres` superuser, either in pgAdmin's Query Tool or with `psql -U postgres -h 127.0.0.1`. The user types the password.

```sql
CREATE USER erp WITH PASSWORD 'erp_secret';
CREATE DATABASE erp OWNER erp;
```

These values match `.env.example`. If the `erp` user already exists, just make sure the password matches.

## Step 4: clone and configure

```powershell
git clone https://github.com/srwrrr/ERP-TD.git
cd ERP-TD
copy .env.example .env
```

Edit `.env` and change exactly one line, `DB_HOST=db`, to:

```
DB_HOST=127.0.0.1
```

Leave everything else as it is (`DB_DATABASE=erp`, `DB_USERNAME=erp`, `DB_PASSWORD=erp_secret`, `APP_URL=http://localhost:8000`).

## Step 5: install dependencies, set up the app, build the frontend

```powershell
composer install
php artisan key:generate
php artisan storage:link
php artisan migrate:fresh --seed
npm install
npm run build
```

- `storage:link` makes uploaded product images show up. On Windows, Laravel creates a directory junction for this, which does not need admin rights.
- `migrate:fresh --seed` wipes the `erp` database and loads the demo data. It is safe here because the database is new.
- `npm run build` writes `public/build/manifest.json`. Without that file, every page fails with "Vite manifest not found".

## Step 6: run it

```powershell
php artisan serve
```

Open http://localhost:8000. Sign in with a demo account from the table in `README.md`; every demo account uses the same password, which is listed there.

`php artisan serve` must stay running during the demo, so tell the user to keep that terminal open. The app does not need a queue worker or scheduler for the demo.

If port 8000 is taken, use `php artisan serve --port=8001` and set `APP_URL=http://localhost:8001` in `.env`.

## Step 7: check that it works (the defence demo path)

Log in as `admin@demo.test` and confirm:

1. The Items list loads (under `/modules/item/items`) and shows products with quality scores.
2. **SKU-0052** (Keychron PBT Keycap Set H152) is a **Draft** with quality errors. Submitting it for review is refused with "Fix the 3 error-level quality issue(s)…".
3. Open any item page. It should load without errors and images should display.

If scores look empty, run `php artisan quality:check`, which re-checks every item.

The full demo is five steps. The user knows it, and it is on the last slide of their deck:
1. Show a draft with a low score.
2. The submit is blocked.
3. Fix the issues and add a photo; the score rises.
4. Submit succeeds. The admin can't approve their own request; a second account (`manager@demo.test`, ideally in a private browser window) approves it and it goes live.
5. A price cut of more than 20% on a live item asks for a reason and waits for a second person's approval.

**To reset the demo afterwards** (this erases all changes made in the app):

```powershell
php artisan migrate:fresh --seed
```

## Troubleshooting

| Symptom | Cause and fix |
|---|---|
| `could not find driver` | `pdo_pgsql` isn't enabled. Enable it in `php.ini` (Herd: Settings → PHP → Extensions), then reopen the terminal. |
| `SQLSTATE[08006] ... password authentication failed for user "erp"` | Step 3's user or password doesn't match `.env`. Run `ALTER USER erp WITH PASSWORD 'erp_secret';` |
| `could not translate host name "db"` | `.env` still says `DB_HOST=db`. Change it to `127.0.0.1`, then run `php artisan config:clear`. |
| `Connection refused` on 5432 | PostgreSQL isn't running. Start it with `Get-Service *postgres* \| Start-Service`, or check that it uses a different port and set `DB_PORT` to match. |
| `Vite manifest not found` | Run `npm run build` again and check that it finishes without errors. |
| `No application encryption key has been specified` | `php artisan key:generate` |
| `composer install` says `requires ext-xxx` | Enable that extension in `php.ini`. Don't use `--ignore-platform-reqs` unless the missing extension is Linux-only. |
| Product images are broken | `php artisan storage:link` |
| Config changes have no effect | `php artisan config:clear` |
| A page shows a Laravel error | Read `storage/logs/laravel.log` and report the error to the user. Don't edit code. |

## Optional: automated tests

Native test runs aren't needed for the demo. `phpunit.xml` forces `DB_HOST=db` and the database `erp_test`, so to run `php artisan test` natively you would have to:
- create `erp_test` (owned by `erp`), and
- add `127.0.0.1 db` to `C:\Windows\System32\drivers\etc\hosts`. That needs admin rights, so ask the user first.

Skip this unless the user asks.

## When you're done

Tell the user:
- the URL,
- which terminal must stay open,
- the reset command,
- anything that didn't work, with the exact error.
