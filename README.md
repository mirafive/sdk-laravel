# MIRA FIVE for Laravel

[MIRA FIVE](https://mirafive.io) for Laravel 12 and 13: revenue attribution and analytics by Cloo
GmbH, compliant with GDPR and TDDDG. One package for both sides of your app:

- **Server events:** a `Mira` facade for events, revenue and touchpoints only your server knows.
  They are sent after the response, so your users never wait for MIRA FIVE, or handed to a queue.
- **The browser SDK:** `@mirafiveScript` prints the script tag with your public key and the consent
  mode you choose.
- **Tests:** `Mira::fake()` records instead of sending, with assertions.

It builds on [`mirafive/sdk-php`](https://github.com/mirafive/sdk-php); everything documented
there works here too. PHP 8.3 or newer.

## Install

```sh
composer require mirafive/sdk-laravel
```

The service provider and the `Mira` facade are discovered automatically. Add the project's keys
(MIRA FIVE dashboard, Settings, Sources) to `.env`:

```dotenv
MIRAFIVE_SECRET_KEY=mira_sk_…
MIRAFIVE_PUBLIC_KEY=mira_pk_…
```

Then check them: the ingest answers whether the key works, and stores nothing.

```sh
php artisan mirafive:check
```

## Quickstart

**1. The browser SDK.** In your layout's `<head>`:

```blade
@mirafiveScript
```

It follows your consent banner (CMP) by default and tracks page views, engagement, outbound
clicks, downloads and form submits on its own. Options: `@mirafiveScript(['consent' => 'analytics'])`.

**2. Who the user is.** For example in a listener for Laravel's `Login` event:

```php
use Illuminate\Auth\Events\Login;
use MiraFive\Laravel\Facades\Mira;

Event::listen(function (Login $event): void {
    Mira::identify(
        userId: (string) $event->user->getAuthIdentifier(),
        traits: ['email' => $event->user->email, 'plan' => $event->user->plan],
        externalIds: ['stripe_customer' => $event->user->stripe_id], // links Stripe's money to this user
    );
});
```

**3. What only your server knows.** Anywhere in a request, job or command:

```php
use MiraFive\Laravel\Facades\Mira;

Mira::forUser($request->user())->track(event: 'report_exported', properties: ['format' => 'csv']);

// Money, in integer minor units: 4900 is 49.00 EUR.
Mira::revenue(
    amount: $invoice->total,
    currency: $invoice->currency,
    userId: (string) $invoice->user_id,
    entryId: 'stripe:'.$invoice->stripe_id,                    // the Stripe connector's copy counts once
    eventId: Mira::eventIdFor('invoice:'.$invoice->id.':paid'), // a retried webhook counts once
);
```

Events wait in memory and leave after the response was sent. Nothing else to set up.

## Configuration

Everything has an environment variable; publish the file only to change the script defaults:

```sh
php artisan vendor:publish --tag=mirafive-config
```

| Variable                     | Default                      | Meaning                                                                                                                     |
| ---------------------------- | ---------------------------- | --------------------------------------------------------------------------------------------------------------------------- |
| `MIRAFIVE_SECRET_KEY`        | (none)                       | The project's secret key, `mira_sk_…`, for server events and revenue. Never in a page                                       |
| `MIRAFIVE_PUBLIC_KEY`        | (none)                       | The project's public key, `mira_pk_…`, printed by `@mirafiveScript`                                                         |
| `MIRAFIVE_HOST`              | `https://events.mirafive.io` | The ingest origin, for a self-hosted or local MIRA FIVE                                                                     |
| `MIRAFIVE_ENABLED`           | `true`                       | `false`: nothing leaves the app and `@mirafiveScript` prints nothing; input is still checked                                |
| `MIRAFIVE_QUEUE`             | (none)                       | A queue (`mirafive`), `connection:queue` (`redis:mirafive`) or `true` (the default queue): batches go to a job instead of being sent after the response. `false` or `0` turns it off |
| `MIRAFIVE_SCRIPT_URL`        | the MIRA FIVE CDN            | Where the browser SDK loads from; for another host, `{host}/sdk/v2/mira.js`                                                 |
| `MIRAFIVE_SCRIPT_INTEGRITY`  | (none)                       | A pinned release's integrity hash (`sha384-…`), with `MIRAFIVE_SCRIPT_URL` set to that release's own URL; both from the dashboard's "Pin this version" |
| `MIRAFIVE_CONSENT`           | `auto`                       | The script's consent mode: `auto` (follow the CMP), `granted`, `denied`, `analytics` (analytics yes, marketing no), `shopify` (a Shopify storefront) |
| `MIRAFIVE_TIMEOUT_MS`        | `3000`                       | Per request to the ingest                                                                                                   |
| `MIRAFIVE_FLUSH_DEADLINE_MS` | `3000`                       | What one flush may spend on attempts and waits together                                                                     |
| `MIRAFIVE_MAX_RETRIES`       | `2`                          | Retries per batch on network errors, timeouts, 408, 429 and 5xx                                                             |

`config/mirafive.php` also has `script.autocapture`: `true`, `false`, or parts to turn off, such
as `['forms' => false, 'outbound' => false]`.

Without a secret key nothing is sent and nothing is logged, which keeps local development quiet;
`php artisan mirafive:check` tells you why.

## API

`MiraFive\Laravel\Facades\Mira` is the container's `MiraFive\Mira`; inject `MiraFive\Mira` if you
prefer. All methods take named arguments and never throw: problems are logged as warnings through
Laravel's logger.

| Method                                                                                              | What it sends                                                                                                                                       |
| --------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Mira::track(event, userId, anonymousId, properties, …)`                                            | A custom event. Names starting with `$` are reserved                                                                                                |
| `Mira::identify(userId, traits, externalIds, …)`                                                    | Who the user is. PII traits are encrypted at rest. `externalIds`: `stripe_customer`, `revenuecat_app_user`, `shopify_customer`, `shopware_customer` |
| `Mira::group(groupId, userId, traits, …)`                                                           | The company or account a user belongs to                                                                                                            |
| `Mira::revenue(amount, currency, entryId, entryKind, refundOf, product, subscription, …)`           | One revenue ledger entry, in integer minor units                                                                                                    |
| `Mira::touchpoint(kind, userId, channel, source, medium, campaign, answer, code, …)`                | A touchpoint that is not a visit: a survey answer, an offline contact, a code                                                                       |
| `Mira::retract(eventId, reason)`                                                                    | Withdraws an event sent before: a lead your CRM marked as spam                                                                                      |
| `Mira::forUser($user)`                                                                              | A client that sends as this user (`getAuthIdentifier()`)                                                                                            |
| `Mira::forRequest($request)`                                                                        | A client that sends the request's IP (for geo, never stored) and user agent with every event                                                        |
| `Mira::with(userId, anonymousId, consent, context)`                                                 | A client with these defaults; the call's own values win                                                                                             |
| `Mira::eventIdFor('order:123:paid')`                                                                | A stable event id from your own key, identical in every MIRA FIVE SDK                                                                               |
| `Mira::flush()`                                                                                     | Sends now (also happens after the response, each job and each Octane request)                                                                       |

Every event method also takes `eventId`, `timestamp` (a date, epoch milliseconds or ISO string;
past dates are fine for backfills), `consent` and `context` (`ip`, `userAgent`, `page`, `app`,
`locale`, `timezone`, `location`). The [sdk-php README](https://github.com/mirafive/sdk-php#api-reference)
documents every argument.

### Revenue

```php
// A subscription payment (the first one and every renewal).
Mira::revenue(
    amount: 999,
    currency: 'EUR',
    userId: 'user_42',
    entryId: 'revenuecat:txn_1000000123',
    product: 'premium_monthly',
    subscription: ['id' => 'sub_42', 'interval' => 'month'], // or intervalCount, periodStart, periodEnd
);

// A refund takes the money back, and the credit of the channels that earned it.
Mira::revenue(
    amount: -999,
    currency: 'EUR',
    userId: 'user_42',
    entryKind: 'refund',
    entryId: 'revenuecat:txn_1000000123:refund',
    refundOf: 'revenuecat:txn_1000000123',
);
```

`entryKind` is `charge` (the default), `subscription_payment` (the default with `subscription`),
`refund` (the default for a negative amount), `dispute` or `dispute_won`. `amount` is what the
customer paid, VAT included. `19.99` is refused: send `1999`.

### Touchpoints

```php
// "How did you hear about us?" on your sign-up form.
Mira::touchpoint(
    kind: 'survey',
    userId: (string) $user->id,
    source: $request->string('heard_from')->value(),     // podcast, instagram, a friend, …
    answer: $request->string('heard_from_text')->value(), // passes MIRA's PII guard
    eventId: Mira::eventIdFor('survey:'.$user->id),
);

// A redeemed partner code.
Mira::touchpoint(kind: 'code', userId: (string) $user->id, channel: 'affiliate', source: 'partner_x', code: 'PARTNER20');
```

A touchpoint needs a user or anonymous id and a `channel` or a `source`. Kinds: `survey`,
`offline`, `code`, `custom`.

## Consent tiers

Server events default to `not_applicable`: a paid invoice is a fact of your business. For events
that describe what a visitor did, pass what your consent banner recorded:

```php
Mira::forUser($user)->track(event: 'search', consent: ['analytics' => true, 'marketing' => false]);
// or MiraFive\Consent::granted(), Consent::analyticsOnly(), Consent::denied()
```

| `consent` on the event                           | Tier    | What MIRA keeps                                                                               |
| ------------------------------------------------ | ------- | --------------------------------------------------------------------------------------------- |
| `not_applicable` (default), no `userId`          | T1      | The event, `anonymous_id` if given, geo from `context.ip` (the IP is discarded)               |
| `not_applicable` with `userId`                   | T2      | Plus `user_id`, traits (PII traits encrypted at rest), revenue per person                     |
| `{ analytics: 'granted' }`                       | T1 / T2 | As above                                                                                      |
| `{ analytics: 'granted', marketing: 'granted' }` | T3      | Plus click ids, and later forwarding to ad platforms                                          |
| `{ analytics: 'denied' \| 'unknown' }`           | T0      | No `user_id`, `anonymous_id` or `session_id`: the event counts, but is not linked to a person |

The browser SDK printed by `@mirafiveScript` follows your consent banner itself (`consent: auto`).

## The script tag

```blade
@mirafiveScript
@mirafiveScript(['consent' => 'analytics', 'autocapture' => ['forms' => false]])
```

| Option        | Default                    | Meaning                                                                                                 |
| ------------- | -------------------------- | ------------------------------------------------------------------------------------------------------- |
| `consent`     | `MIRAFIVE_CONSENT`, `auto` | `auto` follows the CMP; `granted`, `denied`, `analytics` (analytics yes, marketing no), or `shopify`    |
| `autocapture` | `true`                     | `false` turns off all automatic events; or parts: `spa`, `engagement`, `outbound`, `downloads`, `forms` |
| `src`, `host` | from the config            | Where the SDK loads from and where it sends                                                             |
| `integrity`   | `MIRAFIVE_SCRIPT_INTEGRITY` | Subresource Integrity of a pinned release; needs `src` set to that release's own URL                   |
| `debug`       | `false`                    | Logs what the SDK does to the browser console                                                           |
| `nonce`       | Vite's CSP nonce           | A Content Security Policy nonce for both tags                                                           |

It prints the tag the MIRA FIVE dashboard shows: a stub that queues `mira(…)` calls made before the
SDK has loaded, then the SDK from its current major version (`/sdk/v2/mira.js`), which gets fixes
but never a breaking release. Nothing is printed when `MIRAFIVE_ENABLED=false` or without a public
key. It never breaks a page: a secret key, an unknown option or setting, or anything else that goes
wrong prints nothing and is logged as an error, and `php artisan mirafive:check` names it.

## Queues and Octane

By default batches are sent after the response (in `terminating`), so users never wait. To keep
even that off your web servers, hand the batches to a queue:

```dotenv
MIRAFIVE_QUEUE=redis:mirafive
```

Each batch becomes a `MiraFive\Laravel\Queue\SendBatch` job. The job carries no key: the worker
sends with its own `MIRAFIVE_SECRET_KEY`, so set it on workers too. A failed delivery is retried by
the queue (5 tries, backing off 10 s, 1 min, 5 min, 15 min) with the same events and sequence
number, so a job that runs twice is counted once. A batch the ingest refuses for good is logged and
dropped; a worker without a key fails the job.

Events tracked inside a job leave when the job is done. Under **Octane**, events leave after each
request, task and tick, and the client is added to `octane.warm`, so its connection is reused.

## Erasing a person (GDPR Art. 17)

```php
$proof = Mira::deletePerson((string) $customer->id);
$proof->requestId; // the deletion request, listed in the project's privacy log
$proof->deleted;   // rows deleted per table
```

It erases the person with the same effect as the dashboard's People page: events, devices, traits,
ids in other systems and touchpoints. Revenue stays in the totals, without the person. Unlike the
event methods it runs now, not after the response, and throws a `MiraFive\MiraError`. Put it in a
queued job and let the queue retry what can succeed later:

```php
public function handle(): void
{
    try {
        Mira::deletePerson($this->customerId);
    } catch (MiraError $error) {
        $error->retryable ? $this->release(60) : $this->fail($error);
    }
}
```

`retryable` is true for a busy or unreachable ingest and false for a wrong key or a bad id. The
erasure is idempotent: an unknown or already erased person returns zero rows, so a retry is always
safe. Events that name the person afterwards are refused for 30 days: stop sending them. See
[`deletePerson`](https://github.com/mirafive/sdk-php#deletepersonstring-userid-personerasure) in the
sdk-php README. In tests, `Mira::fake()` answers it with an empty proof.

## Testing

```php
use MiraFive\Laravel\Facades\Mira;

it('records the purchase', function () {
    $fake = Mira::fake();

    $this->post('/checkout', ['plan' => 'pro'])->assertOk();

    $fake->assertTracked('checkout_completed');
    $fake->assertRevenue(fn (array $event) => $event['revenue']['amount'] === 4900
        && $event['revenue']['currency'] === 'EUR');
    $fake->assertIdentified('42', fn (array $event) => $event['traits']['plan'] === 'pro');
    $fake->assertNoErrors();
});
```

`Mira::fake()` swaps in a real client on a recording transport: input is checked exactly as in
production, so an event the ingest would refuse fails the test. Assertions: `assertTracked(name,
callback|times)`, `assertNotTracked`, `assertIdentified`, `assertGrouped`, `assertRevenue`,
`assertTouchpoint`, `assertNothingTracked`, `assertNoErrors`; plus `events(?name)`, `errors()` and
`clear()`. Callbacks get the wire event with snake_case keys (`user_id`, `properties`, `revenue`,
`traits`, `external_ids`).

## Troubleshooting

Start with `php artisan mirafive:check`: it shows the host, the keys and the delivery mode, and
asks the ingest whether the key works; nothing is stored or counted.

- **Nothing arrives, nothing is logged.** `MIRAFIVE_SECRET_KEY` is not set (or the config is
  cached: `php artisan config:clear`).
- **`batch dropped: HTTP 401 unknown_key`.** The key is wrong, revoked or from another host.
- **`MIRAFIVE_SECRET_KEY holds a public key`.** Server code needs `mira_sk_…`; `mira_pk_…` is for
  the script tag.
- **`@mirafiveScript` prints nothing.** The log and `php artisan mirafive:check` say why: most
  often `MIRAFIVE_PUBLIC_KEY` holds a secret key (rotate that key if a page was ever served with it
  elsewhere) or `MIRAFIVE_CONSENT` has a value it does not know.
- **Queued batches never arrive.** Run a worker for the queue in `MIRAFIVE_QUEUE`, and set
  `MIRAFIVE_SECRET_KEY` on it.
- **`revenue: amount must be an integer in minor units`.** Send cents: `1999`, not `19.99`.

## Development

```sh
composer install
composer check   # pint --test, phpstan (max, strict, Larastan), pest
```

## License

MIT, Cloo GmbH. See [LICENSE](LICENSE).

## For AI coding assistants

How to add MIRA FIVE to a Laravel app with this version of `mirafive/sdk-laravel`: the setup in
order, then the rules that hold for every MIRA FIVE SDK. Every option and the full API are in this
package's `README.md`.

**Setup, in this order**

1. **Install:** `composer require mirafive/sdk-laravel`. It needs PHP 8.3 and Laravel 12 or 13.
   The service provider and the `Mira` facade are discovered; register nothing.
2. **Keys:** the public key (`mira_pk_…`) goes into `.env` as `MIRAFIVE_PUBLIC_KEY`. The secret key
   (`mira_sk_…`) is `MIRAFIVE_SECRET_KEY` in the server's environment, and the person puts it
   there: never ask for it in a conversation, and never write it into a Blade view, JavaScript, a
   `VITE_` variable or the repository. The SDK refuses the wrong key in each place. A host that
   MIRA FIVE's setup names is `MIRAFIVE_HOST`; without one the default is right.
3. **Browser:** put `@mirafiveScript` in the layout's `<head>`. Page views, route changes,
   engagement, outbound clicks, downloads and form submits are sent from then on; write no code
   for them. Options go in an array: `@mirafiveScript(['autocapture' => ['forms' => false]])`.
4. **Consent:** keep the default `MIRAFIVE_CONSENT=auto`. The SDK follows the site's consent banner
   (Usercentrics, Cookiebot, consentmanager, CCM19, Borlabs, any TCF 2.2 CMP, Google Consent
   Mode). Without consent it stores nothing on the device and still counts, so never gate
   `@mirafiveScript` behind consent yourself. A banner the site built itself calls
   `mira("consent", { analytics: true, marketing: false })` in the page, from its accept and
   decline handlers. `shopify` is for a Shopify storefront only.
5. **Identify:** in a listener for Laravel's `Login` event,
   `Mira::identify(userId: (string) $event->user->getAuthIdentifier(), traits: ['plan' =>
   $event->user->plan])`. The id is the app's own user id, never an email; email, name and phone
   go into the traits, which MIRA FIVE encrypts at rest.
6. **Events:** `Mira::forUser($request->user())->track(event: 'report_exported', properties:
   ['format' => 'csv'])` for what only the server knows. In the browser, on a page that has the
   script tag, call `mira("track", "signup_started", { plan: "pro" })`. A result that must count
   exactly once (a sign-up, a lead, an order) is sent from the server, step 7. Which events count
   as conversions is set in MIRA FIVE, not in code.
7. **Server:** the `Mira` facade, anywhere in a request, job or command. Events leave after the
   response, or go to a queue with `MIRAFIVE_QUEUE` (the worker needs `MIRAFIVE_SECRET_KEY` too).
   Revenue comes only from here: `Mira::revenue(amount: 1999, currency: 'EUR', userId: '42',
   entryId: 'stripe:in_123', eventId: Mira::eventIdFor('order:123:paid'))`. For events that
   describe what a visitor did, pass the banner's recorded choice as `consent:`; server facts
   keep the default `not_applicable`.
8. **Check:** `php artisan mirafive:check` shows the host, the masked keys and the delivery mode,
   and asks the ingest whether the secret key works; it stores nothing and fails with a message
   that says what to fix. In the browser, `@mirafiveScript(['debug' => true])` logs what the SDK
   does to the console. MIRA FIVE then shows the source receiving: Sources in the dashboard, or
   `get_source_health` through MIRA FIVE's MCP server.

**Rules**

- **Money** is sent only from the server: integer minor units plus an ISO 4217 currency
  (`amount: 1999, currency: 'EUR'` is 19.99 EUR), never floats like `19.99`.
- **Count once:** give money an `entryId` from the payment provider (`stripe:in_123`), so the
  Stripe connector and retries do not double it. Give business events a stable id:
  `eventId: Mira::eventIdFor('order:123:paid')`. The same key gives the same id in every SDK.
- **Personal data** never goes into event names or properties.
- **Never block on analytics:** event methods return nothing and never throw. Do not wrap them in
  `try`, do not call `flush()` in a request (the package flushes after the response) and do not
  dispatch your own jobs for them: set `MIRAFIVE_QUEUE` instead.
- **Laravel:** use the `Mira` facade or inject `MiraFive\Mira`; do not construct it yourself.
  Publish `config/mirafive.php` only to change `script.autocapture`.
- **Server events and visitors:** pass the browser's `mira.anonymousId` to your server and set it
  as `anonymousId` on server events, so a purchase joins the visit and its source.
