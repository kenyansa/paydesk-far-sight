# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

PayDesk: merchant onboarding, KYC and M-Pesa (STK Push) payments platform, built as a 5–7 minute live demo. The full spec is in `Instructions-PayDesk.docx`. Treat it as the source of truth for schemas, endpoints and screens.

The build phases are in `plan.md`.

## Tech stack

- **Repo layout:** a monorepo with npm workspaces: `api/` (Laravel), `web/` (Vite), `mobile/` (Expo) and `packages/shared/` (API types, Zod schemas, status labels, en/sw translations).
- **API:** Laravel monolith, Sanctum tokens, RBAC (`merchant`, `admin`, `payer`), queue workers, Pest tests.
- **Data:** PostgreSQL (json columns stored as `jsonb`; enums are varchar + CHECK), Redis (cache/queues), a private storage disk for KYC files.
- **Web:** React + Vite + TypeScript, React Query, Zod, i18n (EN/SW), Jest + RTL.
- **Mobile:** React Native via Expo (TS), payer-facing, 3–4 screens. Payers are users with role `payer`; they use the same password + OTP login, and their history is scoped to their own phone number.
- **Integrations:** Safaricom Daraja (STK Push and STK Query, ngrok callback in dev), Mailpit. Receipts and notifications are **email only**: no SMS.
- **Infra:** Docker Compose (app, queue, postgres, redis, web, mailpit), GitHub Actions (lint, test, build), OpenAPI served at `/api/docs`.

## Commands

PHP and Composer are **not** installed on the host: run all PHP through the `app` container.

```sh
cp .env.example .env && cp api/.env.example api/.env   # first time; fill in secrets
docker compose up -d --build                           # API :8000, Mailpit UI :8025
docker compose exec app php artisan migrate:fresh --seed
docker compose exec app php artisan test                          # Pest (uses paydesk_test DB)
docker compose exec app php artisan test --filter=SchemaTest      # one file / test name
docker compose exec app ./vendor/bin/pint                         # PHP style (api/pint.json)
docker compose exec -e COMPOSER_HOME=/tmp/composer app composer require <pkg>
npm run lint && npm run typecheck && npm run format:check         # TS workspaces
```

Seeded logins: `admin@`, `merchant@`, `gov@`, `payer@paydesk.test`, password `SEED_DEFAULT_PASSWORD` from `api/.env`.

## Backend layout

- Models live in `api/app/Models`. Enums and (from Phase 2) services, controllers and jobs live in `api/app/Modules/<Module>/`.
- Status fields are deliberately **not** mass-assignable. Change them only through the state machines; factories and seeders bypass this for fixtures only.
- `audit_logs` and `ledger_entries` are append-only twice over: the `AppendOnly` model trait throws, and Postgres triggers reject any UPDATE or DELETE (so users with audit history can't be deleted either).
- Schema additions to the spec (approved): `payments.amount > 0` CHECK, unique `users.phone`, and `otp_challenges.public_id`. That random UUID is the only challenge id clients ever see (`challenge_id`); never expose the numeric `id`.
- Tests must run on `paydesk_test`. `phpunit.xml` sets it via `<server>` (Docker env vars would override `<env>`), and `tests/TestCase.php` refuses to run against any other database.
- Throw `App\Support\ApiException($message, $code, $status)` for expected API errors. `ApiExceptionRenderer` turns every exception into `{ message, code, errors? }`.

## Coding rules

- **Always use TypeScript** for all web, mobile, shared and tooling code. Never write plain `.js`/`.jsx`. The Laravel API stays in PHP.
- Keep code modular and well-commented. Backend modules: Auth, Merchants, Kyc, Payments, Reconciliation, Audit. Web: `src/{api,features,components,i18n,types}`.
- API base is `/api/v1`. Every error uses one shape: `{ message, code, errors }`.
- Money is a **bigint in whole KES**. Never use floats or decimals.
- Phone numbers use the `2547XXXXXXXX` format.
- Every state change writes **both** an `audit_logs` row and a `payment_events` row (for payments). `audit_logs` and `ledger_entries` are append-only: never update or delete them.
- Follow the state machines exactly:
  - Merchant: `draft → submitted → under_review → active | rejected`, `rejected → submitted` on resubmit, plus `suspended` (admin only).
  - Payment: `initiated → pending → success | failed | cancelled | timeout`. Terminal states never move backwards, except `success → reversed`.
- M-Pesa callback: store the raw payload, return `{ResultCode: 0}` immediately, and process it asynchronously in `ProcessMpesaCallback`. That job runs in a DB transaction with `SELECT ... FOR UPDATE` and ignores duplicates for payments already in a terminal state.
- `POST /payments` and `POST /pay` require an `Idempotency-Key` (unique per merchant). Same key with the same body returns the original response; same key with a different body returns 409.
- Tests use the fake `MpesaClient` binding. The demo uses the simulator command, so nothing depends on Safaricom being up.
- Follow the build phases in `plan.md`.
- Initialize git if it isn't already, and commit after every major milestone.
- "When committing changes to git, never add a Co-Authored-By line or AI attribution to the commit message."

## Security boundaries

- **Ask before modifying database schemas** (migrations, columns, indexes, constraints, model fields) **or payment logic** (STK Push, callbacks, state transitions, ledger, reversals, reconciliation, idempotency). Explain the change and wait for approval.
- All API keys and secrets (Daraja keys/passkey, callback secret, mail credentials) come from environment variables. Never commit `.env`; keep `.env.example` up to date.
- Auth: password, then a 6-digit OTP (hashed, 5 min expiry, max 5 attempts) before a Sanctum token is issued.
- Rate limits: login 5/min, OTP verify 5 per challenge, payments 30/min per merchant.
- Merchants see only their own data (enforced by `PaymentPolicy` and `MerchantPolicy`). Payment endpoints return `403 merchant_not_active` until KYC is approved.
- KYC files live on a private disk and are served only through signed, short-lived URLs.
- The callback route is `/mpesa/callback/{secret}`: it has no auth, so verify the URL secret (and optionally an IP allowlist).
- Audit these actions: login, failed login, KYC decisions, payment creation, reversals and reconciliation actions.
