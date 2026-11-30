<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Log;
use MiraFive\Laravel\Settings;
use MiraFive\Laravel\View\ScriptTag;

it('prints the browser SDK with the public key', function (): void {
    expect(Blade::render('@mirafiveScript'))->toBe(<<<'HTML'
        <script>
          window.mira = window.mira || function () {
            (mira.q = mira.q || []).push(arguments);
          };
        </script>
        <script async src="https://ingest.test/sdk/v2/mira.js"
          data-key="mira_pk_live_123"></script>
        HTML);
});

it('loads from the CDN for the default host', function (): void {
    config()->set('mirafive.host', 'https://events.mirafive.io');

    expect(Blade::render('@mirafiveScript'))->toContain('src="https://cdn.mirafive.io/sdk/v2/mira.js"'."\n".'  data-host="https://events.mirafive.io"');
});

it('pins a release with its integrity hash, and follows Shopify\'s consent', function (): void {
    config()->set('mirafive.script.src', 'https://ingest.test/sdk/mira@2.5.0.js');
    config()->set('mirafive.script.integrity', 'sha384-abc');

    expect(Blade::render("@mirafiveScript(['consent' => 'shopify'])"))->toContain(<<<'HTML'
        <script async src="https://ingest.test/sdk/mira@2.5.0.js"
          integrity="sha384-abc"
          crossorigin="anonymous"
          data-key="mira_pk_live_123"
          data-consent="shopify"></script>
        HTML);
});

it('takes consent and autocapture from the config and the directive', function (): void {
    config()->set('mirafive.script.consent', 'analytics');
    config()->set('mirafive.script.autocapture', ['forms' => false]);

    expect(Blade::render('@mirafiveScript'))->toContain('data-consent="analytics"'."\n".'  data-forms="false"')
        ->and(Blade::render("@mirafiveScript(['consent' => 'granted', 'autocapture' => false, 'nonce' => 'abc'])"))
        ->toContain('data-consent="granted"')
        ->toContain('data-autocapture="false"')
        ->toContain('<script nonce="abc">');
});

it('prints nothing without a public key or when switched off', function (): void {
    config()->set('mirafive.public_key', null);
    expect(Blade::render('@mirafiveScript'))->toBe('');

    config()->set('mirafive.public_key', 'mira_pk_1');
    config()->set('mirafive.enabled', false);
    app()->forgetInstance(Settings::class);
    app()->forgetInstance(ScriptTag::class);
    expect(Blade::render('@mirafiveScript'))->toBe('');
})->after(fn () => app()->forgetInstance(Settings::class));

it('never prints a secret key', function (): void {
    config()->set('mirafive.public_key', 'mira_sk_live_secretTail');
    Log::spy();

    expect(Blade::render('<p>@mirafiveScript</p>'))->toBe('<p></p>');
    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message): bool => str_contains($message, 'refused to print a secret key') && ! str_contains($message, 'secretTail'));
});

it('renders the page and logs instead of throwing for a wrong option or setting', function (string $config, string $directive, string $logged): void {
    if ($config !== '') {
        config()->set('mirafive.script.consent', $config);
    }

    Log::spy();

    expect(Blade::render("<p>{$directive}</p>"))->toBe('<p></p>');
    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message): bool => str_contains($message, $logged));
})->with([
    'unknown option' => ['', "@mirafiveScript(['mode' => 'full'])", '@mirafiveScript does not know mode'],
    'unknown consent' => ['always', '@mirafiveScript', 'script consent must be one of'],
    'bad autocapture' => ['', "@mirafiveScript(['autocapture' => ['clicks' => false]])", 'script autocapture takes'],
    'bad host' => ['', "@mirafiveScript(['host' => 'events.mirafive.io'])", 'the script host must be an origin'],
]);
