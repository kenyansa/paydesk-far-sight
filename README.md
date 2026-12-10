# PayDesk

Merchant onboarding, KYC and M-Pesa (STK Push) payments.
A merchant registers and uploads KYC documents, an admin approves them, the merchant collects
an M-Pesa payment, a payer pays from the mobile app, and the admin reconciles it all.

- **API:** Laravel (Sanctum, RBAC, queues, Pest), PostgreSQL, Redis. OpenAPI at `/api/docs`.
- **Web portal:** React + Vite + TypeScript for merchants and admins (EN/SW).
- **Mobile app:** Expo (React Native, TypeScript) for payers: log in, pay a merchant, history.
- **Shared:** `packages/shared` holds API types, Zod schemas, status labels and the en/sw strings
  used by both the web and the mobile app.

## Try it: guide for interviewers

**Live demo:** <https://paydesk-xum2.onrender.com> · payer app: <https://paydesk-xum2.onrender.com/pay/>
· API docs: <https://paydesk-xum2.onrender.com/api/docs>

The demo runs on a free server that sleeps when idle, so the first page can take 30–60 seconds
to load. After that it is quick. Nothing needs installing: the portal and the payer app both
run in the browser (the payer app is built for phone screens, so it looks best on a phone).

### Accounts

The login page lists these shared demo accounts with their password. Click one to log in. Their
6-digit login code is shown on screen, because their `@paydesk.test` inboxes don't exist.

| Account                 | Role     | Starts as                                                      |
| ----------------------- | -------- | -------------------------------------------------------------- |
| `admin@paydesk.test`    | Admin    | Reviews KYC, sees every transaction, reconciliation, audit log |
| `merchant@paydesk.test` | Merchant | Kamau Academy: approved, with payments in every state          |
| `gov@paydesk.test`      | Merchant | County Government of Kisumu: KYC waiting for review            |
| `payer@paydesk.test`    | Payer    | Payer app; phone `254712345678` (not a real number)            |

You can also create your own accounts with your real email. Those get their codes, decisions
and receipts by email, exactly as in production.

### About M-Pesa in the demo

Payments go through Safaricom's Daraja **sandbox**, for real: the STK Push prompt appears on a
real phone and you approve it with your M-Pesa PIN. The sandbox only reaches **Safaricom
numbers**. Without one, you can still follow every screen, but the payment ends as "Timed out"
about two minutes after the prompt would have expired. Use small amounts such as KES 1.

A payment moves through these states, and every screen updates on its own:

`Initiated → Pending → Paid | Failed | Cancelled | Timed out` (and `Paid → Reversed` by an admin)

### The full flow, step by step

**1. Register a merchant** (portal home page, "Private business" or "Government entity").

- Fill in your account (use your real email, and your Safaricom number as `2547XXXXXXXX`), then
  the business details.
- Enter the 6-digit code emailed to you to verify your email, then log in (password, then a new
  emailed code).
- **Onboarding:** upload the three required documents. A private business needs a business
  certificate, KRA PIN certificate and national ID; a government entity needs an authorisation
  letter, entity ID and the officer's ID. Any PDF, JPG or PNG up to 5 MB works: the checks are
  simulated. Click **Submit for review**.
- Your status changes to **under review** within seconds, once the automated checks have run.
  Payments stay locked until an admin approves you.

**2. Approve the merchant as the admin.**

- Sign out, then log in with **Admin** from the demo list. You land on the **KYC queue**.
- Open your business (or County Government of Kisumu). Preview each document and read the
  automated check note, then click **Approve** on each document.
- Click **Approve merchant**. The merchant is emailed the decision. (Reject with a reason
  instead to see the resubmission flow.)

**3. Collect a payment as the merchant** (STK Push from the portal).

- Log back in as your merchant. You now land on the **Dashboard**.
- Click **New payment**. Enter the amount, the payer's phone (your Safaricom number) and a
  reference, then **Send payment request**.
- Your phone shows the M-Pesa prompt. Enter your PIN. The payment turns **Paid** with its M-Pesa
  receipt number, a receipt is emailed, and it appears in **Transactions** and the **Ledger**.
- Try the other outcomes: cancel the prompt (**Cancelled**), enter a wrong PIN (**Failed**), or
  ignore it (**Timed out** after about two minutes).

**4. Pay as a payer** (the payer app at `/pay/`).

- On the portal home page, choose **Create a payer account**. Use your real email and your
  Safaricom number: the M-Pesa prompt always goes to the number on the payer's account.
- Verify your email, then open the [payer app](https://paydesk-xum2.onrender.com/pay/) and log
  in. (Logging in as a payer on the portal also
  offers an **Open the payer app in your browser** button.)
- **Pay:** search for the merchant (Kamau Academy, or the one you approved), enter an amount,
  and tap **Pay**. Approve the prompt on your phone and watch the live status turn to **Payment
  successful**.
- **History** lists your payments; tap one for its receipt.
- No Safaricom number? Use **Log in as Payer: Demo Payer** on the payer app's login screen to
  see the screens. Its payments time out, since its number isn't real.

**5. Check it all as the admin.**

- **All transactions:** every merchant's payments, with filters, CSV export and reversal of a
  paid payment.
- **Reconciliation:** pick a date range and **Run reconciliation** to compare payments and the
  ledger with the M-Pesa callbacks. Mismatches can be resolved with a note.
- **Audit log:** every login, failed login, KYC decision, payment and reconciliation action
  from your session.

The API is documented at `/api/docs` (OpenAPI / Swagger UI).

## Architecture

```mermaid
flowchart TB
  subgraph Clients
    WEB["Web portal<br/>React + Vite (merchant, admin)"]
    MOB["Mobile app<br/>Expo / React Native (payer)"]
  end

  subgraph Docker["Docker Compose"]
    NGINX["nginx :8000"]
    APP["Laravel API /api/v1<br/>Auth · Merchants · Kyc · Payments<br/>Reconciliation · Audit"]
    QUEUE["Queue worker<br/>InitiateStkPush · ProcessMpesaCallback<br/>VerifyKycDocuments · mail"]
    SCHED["Scheduler<br/>payments:sweep (every minute)<br/>reconciliation:run (00:30 EAT)"]
    PG[("PostgreSQL<br/>append-only audit_logs + ledger")]
    REDIS[("Redis<br/>queues, cache, Daraja token")]
    DISK[("Private disk<br/>KYC files, signed URLs")]
    MAIL["Mailpit :8025<br/>OTPs, receipts"]
  end

  DARAJA["Safaricom Daraja<br/>STK Push · STK Query"]
  NGROK["ngrok tunnel (dev)"]

  WEB -- "HTTPS / JSON (Vite proxy)" --> NGINX
  MOB -- "HTTPS / JSON" --> NGINX
  NGINX --> APP
  APP --> PG
  APP --> REDIS
  APP --> DISK
  APP -- "dispatch jobs" --> REDIS
  REDIS --> QUEUE
  QUEUE --> PG
  QUEUE --> MAIL
  QUEUE -- "STK Push" --> DARAJA
  SCHED -- "STK Query" --> DARAJA
  DARAJA -- "callback" --> NGROK
  NGROK -- "/api/v1/mpesa/callback/{secret}" --> NGINX
```

How a payment moves:

1. `POST /payments` (merchant) or `POST /pay` (payer app), with an `Idempotency-Key`, creates the
   payment as `initiated` and queues `InitiateStkPush`, which sends the STK Push and sets it to
   `pending` with a 2-minute `expires_at`. The API answers `202` right away.
2. The payer enters their PIN. Daraja calls `/api/v1/mpesa/callback/{secret}`. The API stores the
   raw payload, answers `{ResultCode: 0}` and queues `ProcessMpesaCallback`, which locks the
   payment row, moves it to `success`, `failed` or `cancelled`, writes the ledger credit, the
   `payment_events` and `audit_logs` rows, and emails the receipt. Duplicate callbacks are ignored.
3. If no callback arrives, `payments:sweep` asks Daraja (STK Query) once the prompt has expired,
   and marks the payment `success`, `failed` or `timeout`.
4. Reconciliation compares payments, the ledger and the stored callbacks, and reports five
   mismatch types (callback success but payment not, success without a callback, amount mismatch,
   duplicate receipt, stuck pending). An admin resolves each one with a note.

State machines (no other transitions are possible):

- Merchant: `draft → submitted → under_review → active | rejected`, `rejected → submitted`, plus
  `suspended` (admin only).
- Payment: `initiated → pending → success | failed | cancelled | timeout`, and only
  `success → reversed` after that.

## Repository layout

```
api/              Laravel API (app/Modules/{Auth,Merchants,Kyc,Payments,Reconciliation,Audit})
web/              React + Vite portal (src/{api,features,components,i18n,types})
mobile/           Expo payer app (src/app = screens via Expo Router, src/api, src/components)
packages/shared/  Types, Zod schemas, status tones, en/sw translations
docker/           PHP, nginx and Postgres images and config
compose.yaml      app, nginx, queue, scheduler, postgres, redis, web, mailpit
```

## Setup

You need Docker (with Compose) and Node.js 20 or later. PHP and Composer run inside the `app`
container, so you don't need them on the host.

```sh
# 1. Configuration (fill in DB_PASSWORD in .env and SEED_DEFAULT_PASSWORD in api/.env)
cp .env.example .env
cp api/.env.example api/.env

# 2. JavaScript dependencies (the web container runs Vite from this checkout)
npm install

# 3. Start the stack
docker compose up -d --build

# 4. PHP dependencies, app key, database
docker compose exec -e COMPOSER_HOME=/tmp/composer app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate:fresh --seed
```

Then open:

| What               | Where                               |
| ------------------ | ----------------------------------- |
| Web portal         | http://localhost:5173               |
| API health         | http://localhost:8000/api/v1/health |
| API docs (OpenAPI) | http://localhost:8000/api/docs      |
| Mailpit (OTPs)     | http://localhost:8025               |

Seeded accounts (password: `SEED_DEFAULT_PASSWORD` from `api/.env`):

| Email                   | Role     | State                                                   |
| ----------------------- | -------- | ------------------------------------------------------- |
| `admin@paydesk.test`¹   | admin    | KYC review, all transactions, reconciliation, audit log |
| `merchant@paydesk.test` | merchant | Kamau Academy: active, with payments in every state     |
| `gov@paydesk.test`      | merchant | County Government of Kisumu: KYC under review           |
| `payer@paydesk.test`    | payer    | Mobile app; phone `254712345678`                        |

Every login is password and then a 6-digit code sent by email. With the default mail settings
in `api/.env.example`, the codes and receipts land in Mailpit. If you point the `MAIL_*` settings
at a real SMTP server, they go out as real email, and the seeded `@paydesk.test` addresses can't
receive them, so keep Mailpit for the demo.

¹ Set `SEED_ADMIN_EMAIL` in `api/.env` to seed the admin with a real inbox instead (a Gmail
`you+admin@gmail.com` alias works and doesn't clash with your own merchant account).

### M-Pesa without Safaricom (default for the demo)

Set `MPESA_FAKE=true` in `api/.env` and run `docker compose restart app queue scheduler`. STK
Pushes are then accepted locally, and you complete them with the simulator, which feeds a
realistic Daraja callback through the same code path as the real endpoint:

```sh
docker compose exec app php artisan mpesa:simulate latest              # newest pending payment succeeds
docker compose exec app php artisan mpesa:simulate 42 --code=1032      # payer cancelled
docker compose exec app php artisan mpesa:simulate 42 --code=1         # insufficient funds
docker compose exec app php artisan mpesa:simulate 42 --code=2001      # wrong PIN
docker compose exec app php artisan mpesa:simulate 42 --amount=999     # success, wrong amount (reconciliation flags it)
```

A payment nobody completes times out on its own: the scheduler's sweeper marks it `timeout`
about two minutes after the prompt was sent.

### Real Daraja sandbox with an ngrok callback

1. Create an app on the [Daraja portal](https://developer.safaricom.co.ke/) and note its consumer
   key and secret. The sandbox shortcode is `174379`; copy its Lipa Na M-Pesa Online passkey
   from the portal's sandbox test credentials.
2. Expose the API: `ngrok http 8000`. Copy the `https://….ngrok-free.app` URL.
3. In `api/.env`:

   ```ini
   MPESA_FAKE=false
   MPESA_ENV=sandbox
   MPESA_CONSUMER_KEY=…
   MPESA_CONSUMER_SECRET=…
   MPESA_PASSKEY=…
   MPESA_SHORTCODE=174379
   MPESA_CALLBACK_BASE_URL=https://xxxx.ngrok-free.app
   MPESA_CALLBACK_SECRET=<long random string, e.g. openssl rand -hex 32>
   # optional: MPESA_ALLOWED_IPS=<comma-separated Safaricom callback IPs>
   ```

4. `docker compose restart app queue scheduler`.

Daraja then calls `https://xxxx.ngrok-free.app/api/v1/mpesa/callback/<secret>`. The route has no
login, so the secret in the URL (and the optional IP allowlist) is what protects it: keep it long
and out of git. The ngrok URL changes each time ngrok restarts unless you use a reserved domain,
so update `MPESA_CALLBACK_BASE_URL` when it does. In the sandbox, the STK prompt goes to a real
Safaricom number, so use your own phone as the payer.

### Mobile app

```sh
cd mobile
npx expo start
```

Open it with Expo Go on a phone on the same Wi-Fi as your computer (scan the QR code), or press
`a` / `i` for an Android emulator or iOS simulator. Log in as `payer@paydesk.test`. The hosted
demo also serves this app in the browser at `/pay/` (see "Deploy a public demo").

The app finds the API on its own in development: it uses the computer running `expo start`, on
port 8000. To point it elsewhere, copy `mobile/.env.example` to `mobile/.env` and set
`EXPO_PUBLIC_API_URL` (for example `http://10.0.2.2:8000/api/v1` for the Android emulator, or a
tunnel URL). On WSL2 the phone can't reach port 8000 inside WSL by default: turn on WSL
mirrored networking, or forward the port from Windows
(`netsh interface portproxy add v4tov4 listenport=8000 connectport=8000 connectaddress=<WSL IP>`)
and allow it through the firewall.

Screens:

- **Login + OTP:** payer accounts only. Merchants and admins are told to use the web portal.
- **Pay:** search an active merchant, enter the amount, confirm your M-Pesa number (from your
  account), Pay. Each attempt has one `Idempotency-Key`, so tapping Pay again after a network
  error can't send a second prompt.
- **Payment:** an animated "check your phone" state with the expiry countdown, polled every
  3 seconds, plus Check status. Then success with the M-Pesa receipt and Share receipt, or the
  failure reason with Try again.
- **History:** your payments with status pills, pull-to-refresh and paging. Tap one for its
  receipt.
- EN/SW switch in the header, saved to your account.

## Deploy a public demo (Render + Neon + Brevo, free)

A hosted copy interviewers can use on their own, with no card needed anywhere. One Docker
web service runs everything: nginx serves the built portal, the payer app's browser build
at `/pay/` and the API on the same origin, and supervisord also runs the queue worker and
the scheduler
([`docker/render/Dockerfile`](docker/render/Dockerfile), [`render.yaml`](render.yaml)).

| Part                          | Service                                  | Free-tier notes                                                                            |
| ----------------------------- | ---------------------------------------- | ------------------------------------------------------------------------------------------ |
| Portal, API, queue, scheduler | [Render](https://render.com) web service | Sleeps after ~15 min idle; the next visit takes 30–60 s to wake it. The disk is temporary. |
| PostgreSQL                    | [Neon](https://neon.tech)                | No Redis: queues and cache use the database.                                               |
| Email                         | [Brevo](https://www.brevo.com) HTTP API  | Render's free tier blocks outbound SMTP, so Gmail SMTP won't work there.                   |

**Demo mode** (`DEMO_MODE=true`) is what lets interviewers try it without contacting you:

- The login page lists the shared demo accounts (admin, active merchant, merchant awaiting
  KYC, payer) with their password. Their login code is shown on screen, because their
  `@paydesk.test` inboxes don't exist.
- Anyone can still register with their own email and gets real emailed codes and receipts.
  They can then approve their own merchant as the demo admin.
- **The payer app runs in the browser** at `/pay/`, so nobody has to install Expo. It is the
  same Expo app, exported for the web. It offers the demo payer as a one-tap login, and the
  portal's "use the mobile app" page links to it.
- M-Pesa uses the real Daraja sandbox: the STK prompt reaches Safaricom numbers only.

### Steps

1. **Neon:** create a project and copy its connection string (`postgresql://…?sslmode=require`).
2. **Brevo:** create an account, verify a sender (Senders & IPs → Senders, e.g. your Gmail),
   and create an API key (SMTP & API → API keys).
3. **App key:** `docker compose exec app php artisan key:generate --show`.
4. **Render:** New → Blueprint, pick this repository; Render reads `render.yaml`. Fill in the
   values it asks for: `APP_KEY`, `DB_URL` (Neon), `BREVO_API_KEY`, `MAIL_FROM_ADDRESS` (the
   verified sender), `SEED_DEFAULT_PASSWORD` (public: it is shown on the login page), the four
   `MPESA_*` secrets, and a new `MPESA_CALLBACK_SECRET` (`openssl rand -hex 32`).
5. Deploy. On first start the container migrates, seeds the demo data into the empty database,
   and starts. The app, callback URL and email links all use the service's `onrender.com`
   address automatically.

Each start also runs `kyc:restore-missing-files`: KYC PDFs lost with the temporary disk are
replaced by a labelled placeholder, so the admin preview keeps working. To try the image
locally: `docker build -f docker/render/Dockerfile -t paydesk-render .`

## Checks

```sh
docker compose exec app php artisan test        # Pest (runs on the paydesk_test database)
docker compose exec app ./vendor/bin/pint --test # PHP style
npm run lint && npm run typecheck && npm run format:check
npm test -w web                                  # Jest + RTL (web)
npm test -w mobile                               # Jest + RNTL (mobile)
npm run build -w web
```

GitHub Actions runs all of these on every push, and also bundles the mobile app with
`expo export`.

## Demo script (about 6 minutes)

Preparation, before the audience arrives:

```sh
docker compose up -d
docker compose exec app php artisan migrate:fresh --seed
# api/.env: MPESA_FAKE=true (or the ngrok setup above), then:
docker compose restart app queue scheduler
cd mobile && npx expo start    # open the app on the phone and log in as payer@paydesk.test
```

Have these open: the web portal (http://localhost:5173), Mailpit (http://localhost:8025), a
terminal for the simulator, and the phone with the mobile app.

1. **Onboard (1 min).** On the landing page, choose _Government entity_ and walk through the
   registration stepper (Account → Business details). Show the email code arriving in Mailpit and
   the onboarding checklist with the required documents. _The seeded `gov@paydesk.test` account
   has already finished this step, so the demo carries on with it._
2. **KYC approval (1 min).** Log in as `admin@paydesk.test`. Open the KYC queue, then the County
   Government of Kisumu. Preview a document through its signed link, show the automated
   verification notes, approve each document, then approve the merchant. The merchant gets an
   email, and the action is in the audit log.
3. **STK Push from the portal (1.5 min).** Log in as `gov@paydesk.test`: the dashboard now
   unlocks. Click _New payment_: amount `1500`, payer phone `254712345678`, reference
   `RATES-2041`. The live panel shows _Waiting for the payer to enter their PIN…_ and the
   countdown. Then complete it:

   ```sh
   docker compose exec app php artisan mpesa:simulate latest
   ```

   The panel switches to _Payment received_ with the M-Pesa receipt, and the receipt email is in
   Mailpit. Open the payment in Transactions to show its timeline
   (`initiated → pending → success`).

4. **Payer pays from the mobile app (1.5 min).** On the phone, search for _Kamau_, enter `500`,
   tap _Pay KES 500_. The pending screen pulses with the countdown. Run
   `docker compose exec app php artisan mpesa:simulate latest` and the phone shows the receipt.
   Share it, then open History. For the failure path, pay again and run
   `mpesa:simulate latest --code=1032`: the app shows _cancelled_ and _Try again_. Switch the app
   to Kiswahili to show the translations.
5. **Reconcile (1 min).** Make one mismatch on purpose: pay again from the app and run
   `docker compose exec app php artisan mpesa:simulate latest --amount=499`. As the admin, open
   _Reconciliation_ and run today's date range. The summary shows checked, matched and
   mismatches, including the `amount_mismatch` you just made. Resolve it with a note, then show
   the audit log entries for the KYC decision, the payments and the resolution. (Merchants see
   their balance on the _Ledger_ page.)

If something fails live, switch to the backup recording (below) and keep talking over it.

### Backup recording

Record the full script once the stack is ready, so a network or device failure during the talk
doesn't stop the demo:

- Use a screen recorder that captures the whole desktop, such as OBS Studio. Record the browser,
  the terminal and the phone together (mirror an Android phone with `scrcpy`, or an iPhone with
  QuickTime on a Mac).
- Save it as `docs/demo/paydesk-demo.mp4`, or keep it outside git if it's large and link it here.
- Check before the talk that it plays offline, at full screen.

## Security notes

- Secrets (Daraja keys and passkey, callback secret, mail credentials) come only from
  environment variables. `.env` files are git-ignored; keep the `.env.example` files current.
- Login is password and then a 6-digit OTP (hashed, 5-minute expiry, 5 attempts). Rate limits:
  login 5/min, OTP 5 per challenge, payments 30/min per merchant.
- Merchants see only their own data (`PaymentPolicy`, `MerchantPolicy`). Payment endpoints return
  `403 merchant_not_active` until KYC is approved.
- KYC files are on a private disk and are only served through short-lived signed URLs.
- `audit_logs` and `ledger_entries` are append-only: the model refuses updates and deletes, and
  Postgres triggers reject them too.
- The mobile app keeps its token in the device keychain (Expo SecureStore).
