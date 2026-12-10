# BugTracker

[![CI](https://github.com/GHYounesse/BugTracker/actions/workflows/ci.yml/badge.svg)](https://github.com/GHYounesse/BugTracker/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](LICENSE)
[![PHP](https://img.shields.io/badge/PHP-8.2%2B-777bb4)](composer.json)
[![Symfony](https://img.shields.io/badge/Symfony-7.4%20LTS-000000)](composer.json)

A self-hosted bug/issue tracker built with Symfony. Report bugs, triage them through a status workflow, assign them to teammates, discuss them in threaded comments, and organize everything by project and category — with a partial REST API alongside the web UI.

## Screenshots

### Login & Dashboard

| Login | Dashboard |
|---|---|
| ![Login](docs/screenshots/login.PNG) | ![Dashboard](docs/screenshots/dashboard.PNG) |

### Issue Management

| Issue Detail | User Management |
|---|---|
| ![Issue Detail](docs/screenshots/issue-detail.PNG) | ![User Management](docs/screenshots/user-management.PNG) |

## Features

- **Issue lifecycle** — create, view, and edit issues with status (`new` → `confirmed` → `assigned` → `processed` → `closed`), priority, severity, and multiple file attachments with image previews
- **Threaded comments** on each issue, which can carry their own attachments
- **Projects & Categories** — full CRUD for both, used to organize issues (Projects use in-page modals since they're a single-field resource; Categories get dedicated pages)
- **Dashboard** — issues grouped by status at a glance
- **Authentication** — registration with password confirmation, login with brute-force throttling (5 attempts), CSRF-protected logout, role-based access control (`ROLE_USER` / `ROLE_ADMIN`)
- **Admin user management** — list, view, and delete accounts (admin-only)
- **Partial REST API** via [API Platform](https://api-platform.com/) for `Issue` and `Project` resources (`/api`)

## Email notifications

Assignments, mentions, comments and due-soon reminders are also emailed (each person can turn this off on their profile page). Locally, Mailpit catches everything at http://localhost:8025.

| Setting | What it does |
|---|---|
| `MAILER_DSN` | Where mail is sent (SMTP provider in production) |
| `MAILER_FROM` | Sender of every email, e.g. `BugTracker <no-reply@yourdomain.com>` |
| `DEFAULT_URI` | Public address of the app, used for links in emails sent from console commands |
| `MESSENGER_TRANSPORT_DSN` | `sync://` sends emails immediately (default, no extra process); `doctrine://default` queues them in the database |

With the queue, saving a comment never waits on the mail server, and failed emails are retried 3 times and then kept for inspection. Run a worker next to the app:

```bash
php bin/console messenger:consume async scheduler_default   # sends queued emails + runs scheduled jobs
php bin/console messenger:failed:show            # emails that gave up
php bin/console app:notify-due-soon              # due-soon reminders; the worker runs it every hour (see below)
```

`docker compose up` starts the worker for you.

## Tech stack

- **Backend**: PHP 8.2+, [Symfony 7.4 LTS](https://symfony.com/), Doctrine ORM, Doctrine Migrations
- **API**: API Platform
- **Frontend**: Twig, Bootstrap 5 (dark theme, no build step / no Node dependency)
- **Database**: PostgreSQL 15
- **Auth**: Symfony Security (custom form authenticator, login throttling, CSRF)

## Getting started

### Prerequisites

- PHP 8.2+ with the `ctype`, `iconv`, and `pdo_pgsql` extensions
- [Composer](https://getcomposer.org/)
- [Docker](https://www.docker.com/) (for PostgreSQL via `docker-compose`) — or a PostgreSQL 15 instance of your own

### Setup

```bash
git clone https://github.com/GHYounesse/BugTracker.git
cd BugTracker
composer install
cp .env.example .env
docker compose up -d
php bin/console doctrine:migrations:migrate --no-interaction
```

The database is published on host port **5433** (to avoid clashing with a local PostgreSQL on 5432), and `.env.example` already points `DATABASE_URL` there. `APP_SECRET` ships with a placeholder dev value; set your own random string in `.env` for anything beyond local use.

`docker compose up -d` also starts [Mailpit](https://mailpit.axllent.org/), a local mail catcher: outgoing mail (e.g. password-reset emails) is delivered to `MAILER_DSN=smtp://127.0.0.1:1025` and can be read at **http://localhost:8025**. Nothing is ever sent to real addresses in development.

If your database password contains special characters (`$`, `@`, `%`, etc.), see the note at the bottom of this section before editing `DATABASE_URL` — it's a real gotcha with Symfony's `.env` handling.

### Run it

```bash
symfony server:start
# or, without the Symfony CLI:
php -S 127.0.0.1:8000 -t public
```

Visit `http://127.0.0.1:8000`, register an account, and log in.

### Demo data

```bash
php bin/console app:seed-demo-data            # safe to re-run; only adds what's missing
php bin/console app:seed-demo-data --reset    # wipe what the seeder created, then seed again
```

Seeds a small team (password `password123` for every account), six projects (one archived), ~30 issues in every status with realistic ages, due dates and priorities, comments with `@mentions`, the status/priority/assignee history, and a notification inbox. Sign in as `amina.k` (project admin) to see the busiest view, or use the `demo.*` accounts (admin, project admin, manager, member and an outsider) to exercise the access rules. They are also listed on the landing page, and the app refuses to deactivate, delete or change them. Run `php bin/console app:notify-due-soon` afterwards to watch the due-soon reminders fire. Dev/test only: the command refuses to run in `prod`, unless `DEMO_MODE=1` is set (next section).

### Running a public demo

A real installation never has demo accounts. For a public demo site, set `DEMO_MODE=1` and the app resets itself every night:

1. `DEMO_MODE=1` lets `app:seed-demo-data` run in `prod`, and adds a nightly job to the scheduler.
2. The `worker` service (`messenger:consume async scheduler_default`) runs that job once a day, at **03:00 UTC** unless you set `DEMO_RESET_TIME` (24-hour `HH:MM`, UTC, e.g. `DEMO_RESET_TIME=01:30`). It runs `app:seed-demo-data --wipe-all --yes`, which empties **every** table the app owns (also the accounts, projects and issues visitors created), deletes all uploaded files, and seeds the demo workspace again. Migration history and queued emails are left alone.
3. The same worker runs `app:notify-due-soon` every hour on every installation, demo or not, so no cron entry is needed.

```bash
DEMO_MODE=1 docker compose up --build -d      # demo site
docker compose up --build -d                  # real installation (reminders only)
php bin/console debug:schedule                # see what runs and when
```

`--wipe-all` refuses to run unless `DEMO_MODE=1`, in any environment, so it cannot empty a real database by accident. Never set `DEMO_MODE` on a site with real data. The first seed after a fresh deploy is `php bin/console app:seed-demo-data` (or wait for 03:00); the entrypoint does not seed.

### Running it in Docker

`docker compose up --build` brings up the app itself (FrankenPHP, the same
`Dockerfile` a real deployment would use) alongside the database, instead of
just the bare Postgres container. Visit `http://localhost:8080`. There's no
bind-mount, so this is for testing the container image, not day-to-day
coding — use `symfony server:start`/`php -S` above for that.

### A note on special characters in `DATABASE_URL`

Symfony's `.env` loader treats `$` as the start of a variable reference, and `doctrine.yaml` resolves `%...%` patterns in the DSN as container parameters. If your DB password has either character, percent-encode it (`rawurlencode()`) **and then double every `%`** in the result before pasting it into `DATABASE_URL`, e.g. a password containing `$` encodes to `%24`, which becomes `%%24` in `.env`. Skipping the doubling step produces a cryptic "The parameter \"24\" must be defined" error.

## Project structure

```
src/
  Controller/     # AuthController, IssueController, CategoryController, ProjectController, UserController
  Entity/         # User, Issue, Comment, Project, Category
  Form/           # IssueType, CommentType, CategoryType, ProjectType, RegistrationFormType
  Repository/     # Doctrine repositories
  Security/       # LoginFormAuthenticator
templates/
  issue/, category/, project/, user/, login/, registration/
  partials/       # shared navbar
migrations/       # Doctrine migrations (schema history)
```

## Running checks locally

```bash
php bin/console lint:yaml config
php bin/console lint:twig templates
php bin/console doctrine:schema:validate
composer validate --strict
```

These are exactly what CI runs on every push — see [`.github/workflows/ci.yml`](.github/workflows/ci.yml).

### Automated tests

PHPUnit tests live in `tests/`. They run against a separate `app_test` database, so your dev data is never touched (the tests empty that database before each run). Create it once, then run the suite:

```bash
php bin/console doctrine:database:create --env=test --if-not-exists
php bin/console doctrine:schema:create --env=test
vendor/bin/phpunit
```

After a schema change, rebuild it with `doctrine:schema:drop --force --env=test` followed by `doctrine:schema:create --env=test`. CI does not run the tests yet.

## Roadmap

Things I know are missing and would tackle next, in rough priority order:

- [x] PHPUnit test suite (started: the status endpoint is covered; more to add)
- [ ] Static analysis (PHPStan) and a code style fixer
- [x] Bump Symfony 6.0 → 6.4 LTS
- [x] Bump Symfony 6.4 → 7.4 LTS, alongside API Platform 2.7 → 4.3
- [ ] Style the remaining unstyled pages (user list/show, issue creation form)
- [ ] Live demo deployment

### Feature checklist

Features that would round the app out, most valuable first. Done in order, one at a time.

- [x] Email notifications (assignments, mentions, comments, due-soon reminders; opt-out, queue, configurable sender)
- [x] Kanban board: drag a card to another column, or use its "Move to" menu on touch screens and keyboards (project admins and managers)
- [ ] Dashboard statistics (open vs closed over time, issues per project; the open, overdue and unassigned counts already exist)
- [ ] Search inside comments (issue numbers, summaries and descriptions are already searchable)
- [ ] Edit and delete your own comments
- [ ] Labels / tags in addition to categories
- [ ] Markdown in descriptions and comments, with a preview
- [ ] Watch / subscribe to an issue
- [ ] Bulk actions on issues (each board column is already paginated)
- [ ] Authenticated API (token login) and more resources (comments, categories)
- [ ] CSV export of issues

## License

MIT — see [LICENSE](LICENSE).
