<?php

declare(strict_types=1);

namespace MiraFive\Laravel\View;

use Illuminate\Contracts\Container\Container;
use Illuminate\Foundation\Vite;
use MiraFive\Laravel\Settings;
use MiraFive\MiraError;
use MiraFive\ScriptTag as Tag;
use Psr\Log\LoggerInterface;
use Throwable;

/** What `@mirafiveScript` prints: the browser SDK with the public key. */
final readonly class ScriptTag
{
    private const array OPTIONS = ['consent', 'autocapture', 'src', 'integrity', 'host', 'debug', 'nonce'];

    public function __construct(
        private Settings $settings,
        private Container $app,
        private LoggerInterface $logger,
    ) {}

    /**
     * Nothing when disabled or without a public key. It never throws into the page: a secret key,
     * an unknown option or anything else that goes wrong prints nothing and is logged.
     *
     * @param  array<array-key, mixed>  $options  consent ('auto', 'granted', 'denied', 'analytics', 'shopify'), autocapture (bool or ['forms' => false, …]), src, integrity, host, debug, nonce
     */
    public function render(array $options = []): string
    {
        try {
            if (! $this->settings->enabled) {
                return '';
            }

            $unknown = array_diff(array_keys($options), self::OPTIONS);

            if ($unknown !== []) {
                throw new MiraError('@mirafiveScript does not know '.implode(', ', $unknown).'; it takes '.implode(', ', self::OPTIONS).'.', reason: 'config');
            }

            return Tag::render(
                publicKey: $this->settings->publicKey,
                host: self::string($options, 'host') ?? $this->settings->host,
                src: self::string($options, 'src') ?? $this->settings->scriptSrc,
                consent: self::string($options, 'consent') ?? $this->settings->consent,
                autocapture: self::autocapture($options['autocapture'] ?? $this->settings->autocapture),
                debug: ($options['debug'] ?? false) === true,
                nonce: self::string($options, 'nonce') ?? $this->viteNonce(),
                integrity: self::string($options, 'integrity') ?? $this->settings->scriptIntegrity,
                onError: $this->log(...),
            );
        } catch (Throwable $exception) {
            $this->log($exception);

            return '';
        }
    }

    /** The message only: a trace would carry the arguments, the key among them. */
    private function log(Throwable $problem): void
    {
        try {
            $this->logger->error('[mirafive] the script tag was not printed: '.$problem->getMessage());
        } catch (Throwable) {
            // A broken logger must not break the page either.
        }
    }

    private function viteNonce(): ?string
    {
        return class_exists(Vite::class) && $this->app->bound(Vite::class) ? $this->app->make(Vite::class)->cspNonce() : null;
    }

    /**
     * @return bool|array<string, bool>
     */
    private static function autocapture(mixed $value): bool|array
    {
        if (is_bool($value)) {
            return $value;
        }

        $switches = [];

        foreach (is_array($value) ? $value : [] as $name => $on) {
            $switches[(string) $name] = $on === true;
        }

        return $switches;
    }

    /**
     * @param  array<array-key, mixed>  $options
     */
    private static function string(array $options, string $name): ?string
    {
        $value = $options[$name] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
