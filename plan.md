# PayDesk Build Plan

Each phase ends with a **milestone commit**. Schema or payment-logic changes beyond the spec require the user's approval (CLAUDE.md).

### Phase 0: Repo and tooling

- `git init`, `.gitignore` (`.env`, vendor, node_modules), root `package.json` with workspaces `web`, `mobile`, `packages/*`.
- `packages/shared`: tsconfig, and an empty `types/`, `schemas/`, `status/`, `i18n/{en,sw}.json`.
- Prettier/ESLint (TS) at the root, plus Laravel Pint for PHP.
- ✅ Done when: workspaces install cleanly. Commit "chore: monorepo scaffold".

### Phase 1: Docker, Laravel skeleton, schema, seeders

- `docker-compose.yml`: app (php-fpm + nginx), queue worker, scheduler, postgres, redis, web, mailpit. Health endpoint `GET /api/v1/health`.
- Laravel in `api/` with Sanctum. Module folders under `app/Modules/{Auth,Merchants,Kyc,Payments,Reconciliation,Audit}`.
- `.env.example` with every variable: DB, Redis, mail, Daraja key/secret/passkey/shortcode 174379, callback secret, callback base URL, optional IP allowlist.
- Migrations for all tables in spec §4, with these extras: `users.role` includes `payer`; jsonb + GIN indexes where filtered; CHECK enums; the indexes from §4 (`payments(merchant_id,status,created_at)`, `payments(status,expires_at)`, `mpesa_callbacks(checkout_request_id)`); unique `(merchant_id, idempotency_key)`.
- Eloquent models, enums (PHP backed enums for all statuses), factories.
- Seeders: admin user, active private merchant, government merchant in `submitted`, payer, sample payments across all states.
- Global JSON error handler → `{message, code, errors}`.
- ✅ Done when: `docker compose up` runs, `php artisan migrate --seed` succeeds, `/health` returns 200. Commit.

### Phase 2: Auth, RBAC, audit

- `AuditLogger` service (append-only, captures actor, before/after, ip, user_agent).
- OTP service: 6 digits, hashed, 5 min, max 5 attempts, purpose `login|email_verify`; delivered by queued mail.
- Endpoints: register (merchant private/government; payer), verify-email, login → challenge_id, verify-otp → Sanctum token with role abilities, resend-otp, logout, `GET /me`, `PATCH /me/locale`.
- Role middleware (merchant/admin/payer), rate limiters (login 5/min, OTP 5/challenge).
- Audit login, failed login, register.
- Pest: OTP expiry/attempts, rate limiting, role gating.
- Commit.

### Phase 3: Merchant onboarding and KYC

- Merchant profile + checklist, `PATCH /merchant` (draft only), KYC requirements per type.
- Upload to the private disk (type/size validation); delete while pending/rejected; submit → `submitted` + queue `VerifyKycDocuments` (simulated checks + mock registry note) → `under_review`.
- `MerchantStateMachine` enforcing allowed transitions, writing an audit row on each.
- Admin: KYC queue, merchant detail with **signed short-lived URLs**, per-document decision, approve/reject (reason), suspend. Notification email on decision.
- `MerchantPolicy`, plus `EnsureMerchantActive` middleware → `403 merchant_not_active`.
- Pest: transitions, ownership, signed URL expiry, rejected → resubmit.
- Commit.

### Phase 4: Payments core (M-Pesa)

- `MpesaClient` interface → `DarajaMpesaClient` (OAuth token cached in Redis, STK Push, STK Query) and `FakeMpesaClient` (tests/demo).
- `IdempotencyMiddleware`: same key + same body hash → original response; different body → 409.
- `POST /payments` → `initiated` → queue `InitiateStkPush` → `pending`, store request IDs, `expires_at = now+2m` → 202.
- `PaymentStateMachine`: the only way to change status; writes `payment_events` + audit; terminal states locked except success→reversed.
- Callback `POST /mpesa/callback/{secret}`: verify secret/allowlist, store raw payload (unique hash), return `{ResultCode:0}`, dispatch `ProcessMpesaCallback` (transaction + `lockForUpdate`, result-code mapping 0/1032/1/2001/other, ledger credit, receipt email).
- `payments:sweep` scheduled every minute (STK Query → success/failed/timeout).
- `mpesa:simulate {payment} {--code=0}` demo command.
- List/detail/retry, `PaymentPolicy`, payments rate limit 30/min.
- Payer endpoints: `GET /public/merchants`, `POST /pay` (idempotent), `GET /pay/{id}`, `GET /pay/history` (scoped to payer's phone).
- Pest (spec §7): callback success, duplicate ignored, code mapping, sweeper timeouts, 409 conflict, cross-merchant access denied, KYC gating.
- Commit.

### Phase 5: React web, core screens

- Vite + TS in `web/`, consuming `packages/shared`. Typed API client + React Query hooks, auth context, Zod forms, error boundaries, skeletons, offline banner, lazy routes.
- Design tokens (§6.1): colours, Inter, 4px spacing, 8px radius, AA contrast, status pills with icon + text.
- Screens: landing/choose path, register stepper, verify email, login+OTP, onboarding checklist, under-review page, dashboard (KPI cards + 14-day chart + recent), new payment drawer with live status (3s polling, expiry countdown, retry), transactions table + detail drawer timeline, settings.
- Admin: KYC queue, merchant review (doc preview, per-doc + overall decisions), all transactions.
- Commit.

### Phase 6: Reconciliation, ledger, exports, reversals

- `GET /dashboard/summary`, `GET /ledger` (append-only entries, balance_after).
- `POST /admin/payments/{id}/reverse` → reversed + ledger reversal.
- `ReconciliationService`: the five mismatch types from §3.3, runs + items, resolve with note (audited). Nightly scheduled run.
- `GET /payments/export` CSV (streamed, same filters).
- Admin audit-log endpoint + web pages: ledger, reconciliation, audit log.
- Pest for each mismatch type and reversal.
- Commit.

### Phase 7: Quality, docs, i18n, CI

- Full Kiswahili translations in `packages/shared/i18n`, EN/SW toggle (persisted via `/me/locale`).
- Jest + RTL: StatusPill, NewPayment validation, transactions filters.
- OpenAPI 3 spec served at `/api/docs` (Swagger UI).
- GitHub Actions: Pint + ESLint, Pest (postgres + redis services), Jest, web build.
- Commit.

### Phase 8: Mobile app (Expo), README, demo

- `mobile/` Expo TS app using the shared types/schemas/i18n: Login+OTP, Pay a merchant (search, amount, phone, animated pending → success/failure + retry), History (pull-to-refresh), optional receipt share.
- README: architecture diagram, setup, ngrok callback setup, demo script (onboard → KYC approve → STK Push → simulate callback → reconcile), backup recording.
- Final commit/tag `v1.0-demo`.

### Verification (each phase)

- `docker compose exec app php artisan test` (Pest) passes.
- `npm test -w web` passes, plus `npm run build -w web`.
- Manual flow in the browser and Mailpit (`localhost:8025`) for OTPs/receipts; `php artisan mpesa:simulate` to complete payments without Safaricom.
- End-to-end demo script run before the final tag.
