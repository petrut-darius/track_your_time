# Track Your Time

Web application for logging personal cars, recording circuit lap times, comparing leaderboards, managing friends, and receiving real-time notifications.

## Stack

- **Backend**: PHP 8.4, Symfony 8.1, Doctrine ORM 3, MariaDB 11.8 (configured in DDEV)
- **Auth**: LexikJWTAuthenticationBundle and GesdinetJWTRefreshTokenBundle using HttpOnly cookies (`BEARER`, `refresh_token`)
- **Async & Real-time**: Symfony Messenger (AMQP / Doctrine transport) and Mercure (`dunglas/mercure`) over Server-Sent Events
- **Admin & API Docs**: EasyAdmin 5 (`/admin-trackyourtime`), NelmioApiDocBundle (`/api/doc`)
- **Frontend**: Angular 21 (standalone components, signals, zoneless change detection), Tailwind CSS 4, RxJS, `@domternal/angular`
- **Local Infrastructure**: DDEV (Nginx-FPM, MariaDB, Mercure, phpMyAdmin)

## Repository Layout

```text
.
├── backend/       Symfony API, Doctrine entities, migrations, EasyAdmin, PHPUnit tests
├── frontend/      Angular 21 SPA and proxy configuration
└── .ddev/         DDEV service configuration (PHP 8.4, MariaDB 11.8, Mercure, phpMyAdmin)
```

## Prerequisites

- DDEV and Docker
- Node.js 24 and npm

## Local Setup

### 1. Start DDEV and install backend dependencies

```bash
ddev start
ddev composer install
```

### 2. Configure environment variables

Copy `backend/.env` to `backend/.env.local` (if not already present) and set local values for:

- `APP_SECRET`
- `DATABASE_URL`
- `MESSENGER_TRANSPORT_DSN` (Doctrine by default in `.env`, or AMQP if running RabbitMQ)
- `MAILER_DSN`
- `JWT_PASSPHRASE`
- `MERCURE_URL`, `MERCURE_PUBLIC_URL`, `MERCURE_JWT_SECRET`, `MERCURE_JWT_ISSUER`

Ensure `MERCURE_JWT_SECRET` in `.ddev/.env` matches `MERCURE_JWT_SECRET` in `backend/.env.local`, as the Mercure container reads `.ddev/.env` directly.

### 3. Generate JWT keys (if missing)

```bash
ddev exec php backend/bin/console lexik:jwt:generate-keypair
```

### 4. Run database migrations and load reference data

```bash
ddev exec php backend/bin/console doctrine:migrations:migrate
```

Optional reference-data console commands in `backend/src/Command/`:

```bash
ddev exec php backend/bin/console thepdi:country-action
ddev exec php backend/bin/console thepdi:circuit-action
ddev exec php backend/bin/console thepdi:configuration-action
ddev exec php backend/bin/console thepdi:grade-action
ddev exec php backend/bin/console thepdi:status-action
ddev exec php backend/bin/console thepdi:type-action
ddev exec php backend/bin/console thepdi:manufacture-and-model-action
```

Fixtures can also be loaded via Doctrine Fixtures:

```bash
ddev exec php backend/bin/console doctrine:fixtures:load
```

### 5. Start the Messenger worker

Async messages (`SendEmailMessage`, `CountryActionMessage`, `LiveNotificationMessage`) are routed to the `async` transport with up to 3 retries and a `failed` Doctrine queue. Run a worker to process them and publish Mercure updates:

```bash
ddev exec php backend/bin/console messenger:consume async -vv
```

### 6. Install and run the frontend

```bash
cd frontend
npm install
npm start
```

`npm start` runs `ng serve --proxy-config proxy.conf.json` on `http://localhost:4200`. Requests to `/api` and `/uploads` proxy to `https://track-your-time.ddev.site:30001`, and `/.well-known/mercure` proxies to `https://mercure.track-your-time.ddev.site:8444`.

## API Overview

Most `/api/*` routes require authentication except registration, login, token refresh, password reset, `/api/doc`, and `/api/test`.

- **Auth & Identity**: `/api/register`, `/api/login_check`, `/api/token/refresh`, `/api/logout`, `/api/me`, `/api/reset-password/request`, `/api/reset-password/check-email`, `/api/reset-password/reset`
- **Profile**: `/api/profile` (`GET`, `PATCH`), `/api/user/{id}`
- **Cars**: `/api/cars`, `/api/users/cars`, `/api/users/{id}/cars`, `/api/cars/create`, `/api/cars/{id}`, `/api/cars/{id}/edit`, `/api/cars/{id}/delete`
- **Circuits & Lap Times**: `/api/circuits`, `/api/circuits/{id}`, `/api/circuit/{id}/time/create`, `/api/circuit-time/{id}/delete`
- **Leaderboards**: `/api/leaderboard/{circuitId}`, `/api/friends-leaderboard/{circuitId}`
- **Friends**: `/api/friends`, `/api/friend-requests`, `/api/add-friend/{id}`, `/api/update-friend/{id}`, `/api/remove-friend/{friendId}`
- **Notifications**: `/api/notifications`, `/api/notifications/subscribe`, `/api/notifications/{id}/read`, `/api/notifications/read-all`
- **Reference Data**: `/api/countries`, `/api/grades`, `/api/statuses`, `/api/types`
- **Admin**: `/admin-trackyourtime` (login at `/admin-trackyourtime/login`, requires `ROLE_ADMIN` or `ROLE_SUPER_ADMIN`)

## Testing

Backend (PHPUnit):

```bash
ddev exec php backend/bin/phpunit
```

Frontend (Vitest via Angular CLI):

```bash
cd frontend
npm test
```
