# mirafive/sdk-laravel: guide for coding agents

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
