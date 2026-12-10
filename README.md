# PayDesk

PayDesk lets businesses collect M-Pesa payments. A merchant signs up and uploads KYC documents,
an admin approves them, and the merchant can then request payments by M-Pesa STK Push. Payers can
also pay merchants from the PayDesk payer app. Every payment is recorded in a ledger, receipts are
emailed, and admins can reconcile payments against M-Pesa.

**Live:** <https://paydesk-xum2.onrender.com> · payer app:
<https://paydesk-xum2.onrender.com/pay/> · API docs: <https://paydesk-xum2.onrender.com/api/docs>

The server sleeps when idle, so the first page can take up to a minute to load.

## Process flow

```mermaid
flowchart LR
  A[Merchant registers] --> B[Uploads KYC documents]
  B --> C[Automated checks]
  C --> D{Admin review}
  D -- approve --> E[Merchant active]
  D -- reject --> B
  E --> F[Payment request<br/>merchant portal or payer app]
  F --> G[M-Pesa prompt<br/>on the payer's phone]
  G --> H[Paid · Failed · Cancelled · Timed out]
  H --> I[Receipt email, ledger,<br/>reconciliation, audit log]
```

1. **Register a merchant.** On the home page, choose _Private business_ or _Government entity_.
   Fill in your details, then enter the 6-digit code emailed to you.
2. **Upload KYC documents.** A private business uploads a business certificate, KRA PIN
   certificate and national ID; a government entity uploads an authorisation letter, entity ID
   and the officer's ID (PDF, JPG or PNG, up to 5 MB). Click **Submit for review**. Automated
   checks run within seconds and the application goes to the admin.
3. **Admin approval.** The admin opens the **KYC queue**, previews each document, approves them,
   then clicks **Approve merchant**. The merchant is emailed the decision. A rejected merchant
   sees the reason and can fix and resubmit.
4. **Collect a payment.** The approved merchant clicks **New payment** on the dashboard, enters
   the amount, the payer's phone number and a reference, and sends the request.
5. **Or pay as a payer.** On the home page, choose **Create a payer account**, verify your email,
   then open the payer app at `/pay/`. Pick a merchant, enter an amount and tap **Pay**. The
   M-Pesa prompt goes to the phone number on your account.
6. **Approve on the phone.** The payer enters their M-Pesa PIN. The payment's status updates on
   its own: **Paid** (with the M-Pesa receipt number), **Failed**, **Cancelled**, or **Timed
   out** after about two minutes without an answer. A paid payment emails a receipt and is added
   to the merchant's ledger.
7. **Admin oversight.** **All transactions** shows every payment (with CSV export and reversal of
   paid payments), **Reconciliation** compares payments with the M-Pesa records and flags
   mismatches, and the **Audit log** records every login, KYC decision and payment.

Every login is a password followed by a 6-digit code sent by email.

## Try it

The login page lists these demo accounts and their password. Their login code is shown on screen
instead of emailed.

| Account                 | Role     | Starting point                                      |
| ----------------------- | -------- | --------------------------------------------------- |
| `admin@paydesk.test`    | Admin    | KYC queue, all transactions, reconciliation, audit  |
| `merchant@paydesk.test` | Merchant | Kamau Academy: approved, with sample payments       |
| `gov@paydesk.test`      | Merchant | County Government of Kisumu: waiting for KYC review |
| `payer@paydesk.test`    | Payer    | Payer app (its phone number is not a real one)      |

To follow the whole flow, register your own merchant (step 1), approve it as the demo admin
(step 3), then collect or make a payment (steps 4–6).

**M-Pesa:** payments use Safaricom's Daraja sandbox, so the prompt reaches **Safaricom numbers
only**. Use a small amount such as KES 1. Other numbers can still go through the screens, but
the payment ends as _Timed out_.

## Tech stack

- **API:** Laravel, PostgreSQL, Redis, queue workers, Sanctum tokens, role-based access
  (merchant, admin, payer), OpenAPI docs.
- **Web portal:** React, Vite, TypeScript, React Query, English and Kiswahili.
- **Payer app:** Expo (React Native, TypeScript), also built for the browser at `/pay/`.
- **Payments:** Safaricom Daraja STK Push and STK Query, with callbacks processed by a queue job.
- **Hosting:** Render (one Docker service), Neon (PostgreSQL), Brevo (email).

```
api/              Laravel API (app/Modules: Auth, Merchants, Kyc, Payments, Reconciliation, Audit)
web/              React portal for merchants and admins
mobile/           Expo payer app
packages/shared/  Types, validation schemas, en/sw translations
docker/           Local and production Docker setup
```

## Run locally

You need Docker and Node.js 20 or later.

```sh
cp .env.example .env && cp api/.env.example api/.env   # set DB_PASSWORD and SEED_DEFAULT_PASSWORD
npm install
docker compose up -d --build
docker compose exec -e COMPOSER_HOME=/tmp/composer app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate:fresh --seed
```

The portal is at <http://localhost:5173>, the API docs at <http://localhost:8000/api/docs> and
the emails (login codes, receipts) at <http://localhost:8025>.

To try payments without Safaricom, set `MPESA_FAKE=true` in `api/.env`, restart with
`docker compose restart app queue scheduler`, and complete a payment with
`docker compose exec app php artisan mpesa:simulate latest`.

## Tests

```sh
docker compose exec app php artisan test
npm run lint && npm run typecheck && npm test -w web && npm test -w mobile
```
