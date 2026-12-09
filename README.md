# Setia Sport

An online store and production tracker for a sports equipment shop and custom
jersey workshop in Wonogiri, Indonesia. One Laravel app handles both ready-stock
sales and made-to-order team kits, from checkout to the workshop floor to pickup
or delivery.

**Live:** https://setiasport.com

**Role:** Freelance project for a real client. I built it alone, from gathering
requirements to handover.

## Highlights

- **Order status comes from real work, not from manual updates.** Staff never type
  in an order status. The system derives it from the production stages operators
  complete (design, printing, press, cutting, sewing, finishing and packing). One
  cart and one order code can hold both ready-stock and custom items, and each item
  shows its own progress.
- **Two order flows in one system.** There is ready stock, and there are custom
  pre-orders. A custom pre-order has a live price configurator, a team roster
  (player names, numbers and sizes) and a design mockup that the customer must
  approve before production starts.
- **Workshop staff mark their stage by scanning a QR code.** Each division has its
  own work queue in the staff panel. Workshop workers don't need panel accounts: they
  scan the QR code on a printed worksheet and enter a PIN to mark their stage done.
- **Layered customer-service chatbot.** Messages go through fixed rules, then an
  admin-managed FAQ, then an LLM through OpenRouter with a fallback model, and only
  then to a human. Prompt-injection checks run before a message reaches the model and
  again on its answer. The model can only write text.
- **Built for budget shared hosting, with tests and recorded decisions.** It runs
  without long-running processes: one cron line runs the queue and scheduled jobs.
  There are 1,043 automated tests running on MySQL, and 186 design decisions are
  recorded and referenced in the code as `KEP-xxx`.

**Stack:** Laravel 12, PHP 8.2, Blade, Alpine.js, Tailwind CSS 4, MySQL 8 (local) /
MariaDB 10.11 (CI and production), Pusher Channels (Laravel Reverb locally),
Biteship, OpenRouter, Resend, Docker, PHPUnit, Larastan.

## Screenshots

The interface is in Indonesian. The screenshots use local demo data.

| Custom order: team roster with a live price | Order tracking on a phone |
|---|---|
| ![Step 3 of the custom order form: one row per player with back name, number, size category, size and collar style, next to an order summary whose total updates live](docs/screenshots/custom-order.png) | <img src="docs/screenshots/order-tracking.png" alt="Customer order page on a phone: the order is in production, printing is done, press is in progress, production 30%" width="260"> |

| Staff panel: a work queue per production stage | Customer Service room: answers from the chatbot |
|---|---|
| ![Work queue board with columns for design, printing, press and cutting, each listing the orders waiting at that stage](docs/screenshots/panel-work-queue.png) | ![Customer Service room: conversation list, a chat answered by the automated assistant, quick replies, and customer and order details](docs/screenshots/cs-chatbot.png) |

## What it does

### For customers

- **Catalog.** The storefront is mobile-first and checked down to 320 px wide. It
  covers ready-stock products and custom products such as jerseys, kits, jackets
  and training trousers, and has a portfolio and testimonials.
- **Ready-stock orders.** The customer adds an item to the cart and checks out.
  Stock is reserved at checkout and released again if the order is not paid in time.
- **Custom pre-orders.** The order form has four steps: product, design and
  options, player data, and review. The price updates live as the customer chooses
  options and adds players, with tier pricing by quantity. Each player row holds a
  back name, number, size category, size and collar style. Rows can be typed one by
  one, filled in per size, or pasted from Excel. Names and numbers can still be
  completed on the order page until the design is approved. The customer reviews
  the mockup and approves it by typing their name. Up to three revision rounds are
  included.
- **Payment.** Customers pay by bank transfer or QRIS and upload proof of payment,
  which staff verify by hand. Orders with custom items can start with a down
  payment. The balance can be paid online or in cash at the store. There is no
  payment gateway.
- **Order tracking.** Each order has a private link that is sent by email and can
  be shared with the team. Customers can also look up an order with the order code
  and their email address, or use an optional customer account. The tracking page
  shows each item's progress and masks contact details, because the link is meant
  to be shared.
- **Email notifications** through Resend: order received, payment accepted or
  rejected, mockup ready, balance due, ready for pickup, shipped (with tracking
  number), pickup reminder, cancellation decision and updated invoice.
- **Customer-service chat** on the site, answered first by the chatbot (see below).

### Pickup and delivery

Customers choose one of two options at checkout:

- **Pick up at the store** (the default). When the order is fully paid, the system
  issues a pickup code, and staff check that code when they hand over the order.
  If a ready order has not been collected after a set number of days (3 by
  default), the customer gets a reminder email.
- **Delivery to an address.** The customer enters an address and searches for the
  destination area. Checkout then shows JNE and J&T rates from the Biteship API,
  cheapest first. The server recalculates the parcel weight and the price, so the
  browser can't change them. The owner can turn on free shipping above an amount.
  If rates can't be fetched (Biteship is down or not configured), the order still
  goes through, and staff enter the shipping fee after weighing the parcel.

Shipping itself is manual. A parcel ships only after the order is fully paid.
Staff take it to the courier counter themselves, then enter the courier and
tracking number in the panel. The customer receives the tracking number by email
and on the order page, and can confirm receipt there.

### For staff (internal panel)

- **A work queue per production stage.** Design, printing, press, cutting, sewing,
  and finishing and packing each have their own queue, sorted by due date. Printing
  is tracked per paper roll, because several orders are printed on one roll.
- **Worksheets with QR codes** for workers who don't have a panel account. Opening
  a worksheet changes nothing. The stage moves on only after the worker enters their
  PIN and confirms.
- **Order management**: payment verification, cost adjustments with a type and a
  reason, cancellation requests, handover at the counter, delivery details and
  invoices.
- **Role-based access.** Roles map to permissions, and each production queue needs
  its own permission. The seeded roles are Owner and Admin.
- **Catalog, stock and storefront content**: products, variants, price tiers, size
  charts, incoming stock, banners, portfolio and testimonials.
- **Customer Service room** with quick replies, customer and order details,
  internal notes and management of the chatbot's FAQ.
- **Reports, an activity log and a launch-readiness checklist.** The checklist is
  calculated from the data, for example products without photos or prices, or a
  missing bank account.

### Customer-service chatbot

The chatbot has three automated layers. After those, a person takes over
(`app/Services/AsistenCs.php`).

1. **Fixed rules.** Greetings get a topic menu. Questions about the bank account get
   a fixed answer that sends the customer to their order page, and the bot never
   gives out account numbers in chat. Order status is answered from order data, but
   only in verified conversations: ones opened from the order's private link or by a
   signed-in customer who owns the order. Complaints, price negotiation, payment
   problems, upset customers, requests to change an order and photos go straight to
   an admin.
2. **FAQ.** Admins manage it in the panel, and it is matched by key phrases. When the
   AI layer is on, the FAQ answers by itself only if the match is strong.
3. **LLM through OpenRouter.** The model answers only from store data and the FAQ,
   and returns structured JSON: answer, hand over to an admin, off-topic, or
   manipulation attempt. A fallback model is used if the main one fails, and a
   monthly call limit caps the cost.
4. **An admin** handles everything else.

Prompt injection is checked with fixed rules before a message reaches the model
(`app/Services/PenjagaAi.php`). These rules catch spaced-out letters, leetspeak,
fake role markers and Javanese phrasing. The answer is checked again afterwards for
links, phone numbers, bank names, discount promises and leaked instructions. The AI
has no access to anything except writing text: it cannot confirm payments, change
orders or read other customers' data.

Messages are delivered in real time through Pusher Channels. If no Pusher keys are
set, the chat falls back to polling.

## Engineering notes

- **Status is computed, never edited.** `OrderItemStatus` is the source of truth, and
  `OrderStatusResolver` derives the order status from all of its items. An order
  becomes "ready" only when every item is ready, so the customer comes in once.
- **Money is calculated from rows, not stored as totals.** Order totals, amounts paid
  and balances are calculated from line items, adjustments and payment rows. Prices
  and shipping weight are always recalculated on the server.
- **Third-party failures don't block orders.** If Biteship fails, staff enter the
  shipping fee. If Resend fails, the failure is recorded and staff are prompted to
  contact the customer on WhatsApp. If there are no Pusher keys, the chat polls
  instead.
- **Designed for shared hosting.** The host offers no daemons, no WebSockets, no
  Node and no `proc_open`. One cron line runs `schedule:run`, which also works the
  email queue. Pusher carries the real-time chat, and built assets are committed in
  `public/build`.
- **Security work** includes a nonce-based Content Security Policy, rate limits on
  lookups and uploads, private storage for payment proofs and long random tokens for
  order and worksheet links.
- **Quality checks:** 1,043 PHPUnit tests running on MySQL, and Larastan at level 5.
  `deploy/periksa.sh` runs the full local CI.

## Documentation and the decision log

The documentation in [`docs/`](docs/) is written in Indonesian, as are the
interface, the code comments and the commit messages.

- [`docs/08-log-keputusan.md`](docs/08-log-keputusan.md) is the decision log: 186
  numbered decisions, each with its reasoning. The code refers to them as
  `KEP-xxx`. Where another document disagrees with the log, the log is correct.
- [`docs/12-deploy.md`](docs/12-deploy.md) is the deployment guide for shared
  hosting.
- [`docs/11-panduan-visual.md`](docs/11-panduan-visual.md) is the visual guide:
  colour tokens, typography and layout rules.
- [`docs/README.md`](docs/README.md) is the index of the original design documents
  (order flow, customer and staff journeys, data model, architecture).

These Indonesian words appear often in the code:

| Word | Meaning |
|---|---|
| pesanan | order |
| antrian | work queue |
| lacak | track |
| pengiriman | shipping |
| ongkir | shipping fee |
| serah terima | handover |
| kustom | custom |
| panel | staff panel |

## Running locally

All you need is Docker. PHP, Composer and MySQL run in containers. The built
front-end assets are committed, so Node is only needed if you change
`resources/css` or `resources/js`.

```bash
cp .env.example .env
docker compose up -d
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
```

The first `docker compose up -d` takes longer, because the container installs its
PHP dependencies into a separate volume (see "Why the local setup looks like this").

| Service | Address |
|---|---|
| Web app | http://localhost:8080 |
| Adminer (database UI) | http://localhost:8081, server `db`, credentials as in `.env.example` |
| MySQL | `localhost:3307` |
| Reverb (local stand-in for Pusher) | `localhost:8082` |
| Scheduler | Runs `schedule:work` and replaces cron |

### Seeded staff accounts

The seeder creates these accounts only on an empty database. Sign in through the
"Masuk staf" link in the site footer.

| Email | Role | Can do |
|---|---|---|
| owner@setiasport.test | Owner | Everything, including settings, users and reports |
| admin@setiasport.test | Admin | Daily operations |

Both accounts use the password `password` locally. In production the seeder sets
a random password instead, and the owner sets their own with
`php artisan staf:sandi`.

### Configuration

All settings are listed in [`.env.example`](.env.example). Its defaults keep every
outside service switched off, so the app runs without any keys:

- `MAIL_MAILER=log` writes emails to `storage/logs/laravel.log` instead of sending
  them through Resend.
- `ONGKIR_PENYEDIA=mati` turns off rate checking, so staff enter shipping fees by
  hand. To use Biteship, set `ONGKIR_PENYEDIA=biteship` and `BITESHIP_KUNCI`, then
  set the store's origin area in the panel settings.
- If `OPENROUTER_API_KEY` is empty, the chatbot uses only fixed rules and the FAQ.
- If the Pusher keys are empty, the chat polls instead of updating in real time.

To try the real-time chat against the bundled Reverb container, put these values in
`.env` and run `docker compose up -d` again. The keys can be any strings, because
they only connect the app to the local Reverb container.

```dotenv
PUSHER_APP_ID=setiasport-local
PUSHER_APP_KEY=local-key
PUSHER_APP_SECRET=local-secret
PUSHER_HOST=reverb
PUSHER_PORT=8080
PUSHER_SCHEME=http
PUSHER_CLIENT_HOST=localhost
PUSHER_CLIENT_PORT=8082
PUSHER_CLIENT_TLS=false
```

Open the site in one tab and the Customer Service room in the staff panel in
another to try both sides.

## Tests

Tests run on MySQL, not in-memory SQLite. The schema uses JSON columns and unique
indexes on nullable columns, which behave differently across database engines, so
a test that passes on SQLite could still fail in production. Tests use a separate
`setiasport_test` database, so `migrate:fresh` never wipes your development data.

Docker Compose creates only the main database. Create the test database once:

```bash
docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD"' <<'SQL'
CREATE DATABASE IF NOT EXISTS setiasport_test;
GRANT ALL PRIVILEGES ON setiasport_test.* TO 'setiasport'@'%';
SQL
```

Then run the tests:

```bash
docker compose exec app php artisan test --compact                                   # all tests
docker compose exec app php artisan test --compact tests/Feature/ChatbotKetatTest.php # one file
bash deploy/periksa.sh                                                               # full local CI
```

`deploy/periksa.sh` checks that `public/build` matches the source, runs Larastan,
audits Composer and npm dependencies, and runs the tests, which take about 10
minutes. Don't run two test runs at once, because they share one test database. The
GitHub Actions workflow runs the same checks against MariaDB 10.11, but only when
started by hand.

## Common commands

```bash
docker compose exec app php artisan migrate:fresh --seed   # rebuild the database
docker compose exec app php artisan tinker                 # REPL
docker compose logs -f app                                 # Apache logs
docker compose exec app php artisan schedule:run           # run scheduled jobs once
docker compose exec app php artisan queue:work             # process the email queue
docker compose exec app composer require vendor/package    # Composer runs inside the container
docker compose down                                        # stop everything
```

## Why the local setup looks like this

The local environment copies the shared host as closely as possible, so problems
show up before deployment:

- **Apache, not nginx.** The host runs Apache, so `.htaccess` and `mod_rewrite`
  behave the same in both places.
- **The document root is `public/`.** Application code, `.env` and `storage/` are
  out of the browser's reach, just as in production.
- **`php.ini` copies the host's limits** (upload size, memory). An upload that
  would fail in production fails locally too.
- **A `scheduler` service replaces cron.** In production it is one crontab line.
  Nothing depends on Supervisor or other long-running processes.
- **GD is compiled with WebP.** Product images are converted to WebP, and the code
  falls back to JPEG if a server lacks WebP support.
- **`vendor/` and `node_modules/` live in Docker volumes, not on the Windows mount.**
  This is the one choice made for speed rather than to copy production. OPcache
  checks the timestamp of every cached file, and each check across the Windows
  mount is slow. With the vendor files on the mount, a page took 5 to 7 seconds;
  in a Linux volume it takes about 200 ms. Application code stays on the mount, so
  edits still show up immediately. The trade-off is that Composer runs inside the
  container. A `composer install` on the host is only for IDE autocompletion; both
  read the same `composer.lock`.

## Deployment

The site runs on shared hosting and is deployed with `deploy/rilis.sh`. The steps,
the cron line, the webhooks and the post-release checks are in
[`docs/12-deploy.md`](docs/12-deploy.md) (Indonesian).

## Project structure

```
app/Enums/              Order, item and production statuses (OrderStatus, OrderItemStatus, ProductionStage)
app/Services/           Domain logic: OrderStatusResolver, PriceCalculator, Checkout,
                        ReservasiStok (stock reservation), AlurPesanan (order flow),
                        AlurDesain (design approval), RosterPemain (team roster),
                        and the chatbot: AsistenCs (layers), PencocokFaq (FAQ matching),
                        AsistenAi (OpenRouter), PenjagaAi (input and output guard)
app/Services/Ongkir/    Shipping rates: Biteship behind a provider interface, plus store shipping rules
app/Mail/Transport/     Resend over its HTTP API instead of SMTP
app/Http/Controllers/   Publik/ (storefront), Panel/ (staff panel), Webhook/ (Resend delivery status)
resources/views/        publik/ (storefront), panel/ (staff tools), emails/ (inline-styled emails)
routes/console.php      Scheduled jobs, all started by one cron line
database/seeders/       Roles and permissions, settings, sample catalog, starter chatbot FAQ
docker/                 PHP-Apache image, vhost and php.ini
deploy/                 Local CI script and deployment scripts
docs/                   Design documents and the decision log (Indonesian)
tests/                  PHPUnit tests, almost all of them feature tests
```

## Author

**Obietama Ilham Rafsanjani**

- GitHub: https://github.com/obietamawork
- LinkedIn: https://www.linkedin.com/in/obietama-ilham-rafsanjani-53bba31b8
