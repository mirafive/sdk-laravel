<?php

declare(strict_types=1);

namespace MiraFive\Laravel;

use MiraFive\Mira;
use MiraFive\ScriptTag;

/** `config/mirafive.php`, read and checked once. */
final readonly class Settings
{
    /**
     * @param  bool|array<string, bool>  $autocapture
     */
    public function __construct(
        public bool $enabled = true,
        public string $secretKey = '',
        public string $publicKey = '',
        public string $host = Mira::DEFAULT_HOST,
        public ?string $queueConnection = null,
        public ?string $queue = null,
        public ?string $scriptSrc = null,
        public ?string $scriptIntegrity = null,
        public string $consent = 'auto',
        public bool|array $autocapture = true,
        public int $timeoutMs = 3_000,
        public int $flushDeadlineMs = 3_000,
        public int $maxRetries = 2,
    ) {}

    /**
     * @param  array<array-key, mixed>  $config
     */
    public static function fromConfig(array $config): self
    {
        [$connection, $queue] = self::queue($config['queue'] ?? null);
        $script = is_array($config['script'] ?? null) ? $config['script'] : [];
        $autocapture = $script['autocapture'] ?? true;

        return new self(
            enabled: filter_var($config['enabled'] ?? true, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,
            secretKey: self::string($config['secret_key'] ?? null) ?? '',
            publicKey: self::string($config['public_key'] ?? null) ?? '',
            host: rtrim(self::string($config['host'] ?? null) ?? Mira::DEFAULT_HOST, '/'),
            queueConnection: $connection,
            queue: $queue,
            scriptSrc: self::string($script['src'] ?? null),
            scriptIntegrity: self::string($script['integrity'] ?? null),
            consent: self::string($script['consent'] ?? null) ?? 'auto',
            autocapture: is_bool($autocapture) ? $autocapture : self::switches($autocapture),
            timeoutMs: self::int($config['timeout_ms'] ?? null, 3_000),
            flushDeadlineMs: self::int($config['flush_deadline_ms'] ?? null, 3_000),
            maxRetries: self::int($config['max_retries'] ?? null, 2),
        );
    }

    /** Whether server events leave the app. */
    public function sends(): bool
    {
        return $this->enabled && $this->secretKey !== '';
    }

    public function queued(): bool
    {
        return $this->queue !== null || $this->queueConnection !== null;
    }

    /** The key with its secret part hidden, safe to print: `mira_sk_ab12…`. */
    public function maskedSecretKey(): string
    {
        return $this->secretKey === '' ? '(none)' : self::mask($this->secretKey);
    }

    /** Masked like the secret key, so a secret key put here by mistake is never printed either. */
    public function maskedPublicKey(): string
    {
        return match (true) {
            $this->publicKey === '' => '(none, @mirafiveScript prints nothing)',
            ScriptTag::isSecretKey($this->publicKey) => '(a secret key!)',
            default => self::mask($this->publicKey),
        };
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private static function queue(mixed $value): array
    {
        $value = is_bool($value) ? $value : self::string($value);
        // MIRAFIVE_QUEUE=1, true, on or yes means the default queue; 0, false, off, no or null means none.
        $switch = is_string($value) ? filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) : $value;

        if ($switch === true) {
            return [null, 'default'];
        }

        if (! is_string($value) || $switch === false || in_array(strtolower($value), ['null', 'sync:'], true)) {
            return [null, null];
        }

        if (! str_contains($value, ':')) {
            return [null, $value];
        }

        [$connection, $queue] = explode(':', $value, 2);

        return [self::string($connection), self::string($queue)];
    }

    /**
     * @return array<string, bool>
     */
    private static function switches(mixed $value): array
    {
        $switches = [];

        foreach (is_array($value) ? $value : [] as $name => $on) {
            if (is_string($name)) {
                $switches[$name] = filter_var($on, FILTER_VALIDATE_BOOL);
            }
        }

        return $switches;
    }

    private static function mask(string $key): string
    {
        return substr($key, 0, 12).'…';
    }

    private static function int(mixed $value, int $default): int
    {
        return is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : $default;
    }

    private static function string(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
