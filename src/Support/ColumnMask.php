<?php

declare(strict_types=1);

namespace Datomatic\LaravelDatabaseMcp\Support;

use const JSON_BIGINT_AS_STRING;
use const JSON_PRESERVE_ZERO_FRACTION;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

use Illuminate\Support\Str;
use RuntimeException;
use stdClass;

use function array_key_exists;
use function hash_hmac;
use function in_array;
use function intdiv;
use function is_array;
use function is_scalar;
use function is_string;
use function json_decode;
use function json_encode;
use function max;
use function mb_strlen;
use function mb_strrpos;
use function mb_substr;
use function min;
use function str_contains;
use function str_repeat;
use function substr;

/**
 * How a sensitive column is anonymised in tool output, and whether the
 * assistant may look rows up by its exact value.
 */
final readonly class ColumnMask
{
    /**
     * @var list<string>
     */
    public const array STRATEGIES = ['redact', 'partial', 'email', 'hash'];

    /**
     * Strategy reported for a column whose JSON keys are masked one by one.
     * It is set through "keys", not as a "strategy" value.
     */
    public const string JSON = 'json';

    /**
     * @param  array<string, self>  $keys  masks of a JSON column, keyed by key pattern
     */
    public function __construct(
        public string $strategy,
        public bool $searchable = false,
        public int $visible = 4,
        public array $keys = [],
    ) {}

    /**
     * Build a mask from its config entry: a strategy name, or an array with
     * "strategy", "searchable" and "visible" keys. An unknown strategy falls
     * back to "redact" so a typo never exposes the value. An array with "keys"
     * masks single keys of a JSON column, and is never searchable.
     *
     * @param  string|array{strategy?: string, searchable?: bool, visible?: int, keys?: mixed}  $config
     */
    public static function fromConfig(string|array $config): self
    {
        $config = is_array($config) ? $config : ['strategy' => $config];
        $strategy = $config['strategy'] ?? 'redact';

        if (array_key_exists('keys', $config)) {
            return new self(self::JSON, keys: self::keyMasks($config['keys']));
        }

        return new self(
            is_string($strategy) && in_array($strategy, self::STRATEGIES, true) ? $strategy : 'redact',
            (bool) ($config['searchable'] ?? false),
            max(0, (int) ($config['visible'] ?? 4)),
        );
    }

    public function apply(mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        if (! is_scalar($value)) {
            return '***';
        }

        $value = (string) $value;

        return match ($this->strategy) {
            'partial' => $this->partial($value),
            'email' => $this->email($value),
            'hash' => $this->hash($value),
            self::JSON => $this->json($value),
            default => '***',
        };
    }

    /**
     * @return array<string, self>
     */
    private static function keyMasks(mixed $keys): array
    {
        $masks = [];

        foreach (is_array($keys) ? $keys : [] as $pattern => $config) {
            if (is_string($pattern)) {
                $masks[$pattern] = self::fromConfig(is_string($config) || is_array($config) ? $config : 'redact');
            }
        }

        return $masks;
    }

    /**
     * Mask the configured keys of a JSON document. A value that is not a JSON
     * object or array is redacted as a whole, so nothing leaks unread.
     */
    private function json(string $value): string
    {
        $document = json_decode($value, false, 512, JSON_BIGINT_AS_STRING);

        if ($this->keys === [] || (! is_array($document) && ! $document instanceof stdClass)) {
            return '***';
        }

        $encoded = json_encode(
            $this->maskNode($document, ''),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION,
        );

        return $encoded === false ? '***' : $encoded;
    }

    /**
     * @param  array<array-key, mixed>|stdClass  $node
     * @return array<array-key, mixed>|stdClass
     */
    private function maskNode(array|stdClass $node, string $path): array|stdClass
    {
        $masked = [];

        foreach ((array) $node as $key => $child) {
            $childPath = $path === '' ? (string) $key : "{$path}.{$key}";
            $mask = $this->keyMask((string) $key, $childPath);

            $masked[$key] = match (true) {
                $mask instanceof self => $mask->apply($child),
                is_array($child), $child instanceof stdClass => $this->maskNode($child, $childPath),
                default => $child,
            };
        }

        return $node instanceof stdClass ? (object) $masked : $masked;
    }

    /**
     * A pattern without dots matches the key name at any depth, a pattern with
     * dots matches the full path ("billing.email", "items.*.name"). The first
     * matching pattern wins.
     */
    private function keyMask(string $key, string $path): ?self
    {
        foreach ($this->keys as $pattern => $mask) {
            if (Str::is((string) $pattern, str_contains((string) $pattern, '.') ? $path : $key)) {
                return $mask;
            }
        }

        return null;
    }

    /**
     * Keep only the last characters, never more than a third of the value so
     * short values are not given away almost entirely.
     */
    private function partial(string $value): string
    {
        $length = mb_strlen($value);
        $visible = min($this->visible, intdiv($length, 3));

        return str_repeat('*', $length - $visible).mb_substr($value, $length - $visible);
    }

    private function email(string $value): string
    {
        $at = mb_strrpos($value, '@');

        if ($at === false || $at === 0) {
            return '***';
        }

        return mb_substr($value, 0, 1).'***'.mb_substr($value, $at);
    }

    /**
     * A keyed hash (HMAC) gives a stable pseudonym: the same value always maps
     * to the same token, so rows can be counted and correlated. Without the key
     * low-entropy values (phone numbers, tax codes) could be brute-forced.
     */
    private function hash(string $value): string
    {
        $key = config('database-mcp.mask_key') ?: config('app.key');

        throw_if(! is_string($key) || $key === '', RuntimeException::class, 'The "hash" mask needs a key: set DATABASE_MCP_MASK_KEY or APP_KEY.');

        return substr(hash_hmac('sha256', $value, $key), 0, 16);
    }
}
