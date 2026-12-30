<?php

namespace App\Models;

use App\Enums\TextScaleLevel;
use App\Liquid\Filters\StandardFilters;
use App\Liquid\LiquidConfiguration;
use App\Liquid\PluginLiquidEnvironment;
use App\Plugins\PluginHandler;
use App\Plugins\PluginRegistry;
use App\Services\Plugin\Parsers\ResponseParserRegistry;
use App\Services\Plugin\Transform\TransformException;
use App\Services\Plugin\Transform\TransformService;
use App\Support\CustomFieldValidator;
use App\Support\UserBladeExecution;
use Carbon\Carbon;
use Closure;
use DateTimeInterface;
use Dom\HTMLDocument;
use Exception;
use GuzzleHttp\Exception\ConnectTimeoutException;
use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\Exception\ResponseTimeoutException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonException;
use Keepsuit\Liquid\Exceptions\LiquidException;
use stdClass;
use Stevebauman\Purify\Facades\Purify;
use Symfony\Component\Yaml\Yaml;

class Plugin extends Model
{
    use HasFactory;

    /** Maximum length of the stored transform error (message plus script output). */
    private const MAX_TRANSFORM_ERROR_LENGTH = 8192;

    protected $guarded = ['id'];

    protected $casts = [
        'data_payload' => 'json',
        'data_payload_updated_at' => 'datetime',
        'data_timeout_cache' => 'integer',
        'is_native' => 'boolean',
        'markup_language' => 'string',
        'configuration' => 'json',
        'configuration_template' => 'json',
        'no_bleed' => 'boolean',
        'dark_mode' => 'boolean',
        'preferred_renderer' => 'string',
        'framework_version' => 'string',
        'plugin_type' => 'string',
        'alias' => 'boolean',
        'current_image_metadata' => 'array',
        'transform_language' => 'string',
        'transform_failed_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model): void {
            if (empty($model->uuid)) {
                $model->uuid = Str::uuid();
            }
        });

        static::updating(function ($model): void {
            // Reset image cache when any markup or render-affecting settings change
            if ($model->isDirty([
                'render_markup',
                'render_markup_half_horizontal',
                'render_markup_half_vertical',
                'render_markup_quadrant',
                'render_markup_shared',
                'render_markup_view',
                'markup_language',
                'no_bleed',
                'dark_mode',
                'configuration',
                'configuration_template',
                'data_strategy',
                'polling_url',
                'polling_verb',
                'polling_header',
                'polling_body',
                'data_payload',
                'preferred_renderer',
                'framework_version',
                'transform_code',
                'transform_language',
            ])) {
                $model->current_image = null;
                $model->current_image_metadata = null;
            }
        });

        // Sanitize configuration template on save
        static::saving(function ($model): void {
            $model->sanitizeTemplate();
        });

        static::deleting(function (Plugin $model): void {
            PlaylistItem::query()
                ->whereJsonContains('mashup->plugin_ids', $model->id)
                ->delete();
        });
    }

    public const CUSTOM_FIELDS_KEY = 'custom_fields';

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Clear the cached generated image UUID and metadata so the next render can regenerate.
     */
    public function clearCurrentImage(): void
    {
        $this->update([
            'current_image' => null,
            'current_image_metadata' => null,
        ]);
    }

    public function resolvedFrameworkVersion(): string
    {
        return $this->framework_version ?? config('trmnl-blade.framework_version');
    }

    public static function normalizeImportedFrameworkVersion(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_string($value)) {
            return null;
        }

        if (strcasecmp($value, 'latest') === 0) {
            return null;
        }

        return $value;
    }

    public static function frameworkVersionForSettingsExport(?string $stored): string
    {
        return $stored ?? 'latest';
    }

    public static function validateFrameworkVersion(mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! is_string($value) || ! preg_match('/^\d+\.\d+\.\d+$/', $value)) {
            $fail('Framework version must be in X.Y.Z format.');

            return;
        }

        if (version_compare($value, '2.0.0', '<')) {
            $fail('Framework version must be at least 2.0.0.');

            return;
        }

        if (version_compare($value, '4.0.0', '>=')) {
            $fail('Framework version must be lower than 4.0.0.');
        }
    }

    /**
     * YAML for the custom_fields editor
     */
    public function getCustomFieldsEditorYaml(): string
    {
        $template = $this->configuration_template;
        $list = $template[self::CUSTOM_FIELDS_KEY] ?? null;
        if ($list === null || $list === []) {
            return '';
        }

        return Yaml::dump($list, 4, 2);
    }

    /**
     * Parse editor YAML and return configuration_template for DB (custom_fields key). Returns null when empty.
     */
    public static function configurationTemplateFromCustomFieldsYaml(string $yaml, ?array $existingTemplate): ?array
    {
        $list = $yaml !== '' ? Yaml::parse($yaml) : [];
        if ($list === null || (is_array($list) && $list === [])) {
            return null;
        }

        $template = $existingTemplate ?? [];
        $template[self::CUSTOM_FIELDS_KEY] = is_array($list) ? $list : [];

        return $template;
    }

    /**
     * Validate that each custom field entry has field_type and name. For use with parsed editor YAML.
     *
     * @param  array<int, array<string, mixed>>  $list
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public static function validateCustomFieldsList(array $list): void
    {
        $validator = \Illuminate\Support\Facades\Validator::make(
            ['custom_fields' => $list],
            [
                'custom_fields' => ['required', 'array'],
                'custom_fields.*.field_type' => ['required', 'string'],
                'custom_fields.*.name' => ['required', 'string'],
                'custom_fields.*.group' => ['nullable', 'string'],
            ],
            [
                'custom_fields.*.field_type.required' => 'Each custom field must have a field_type.',
                'custom_fields.*.name.required' => 'Each custom field must have a name.',
            ]
        );

        $validator->validate();
    }

    // sanitize configuration template descriptions and help texts (since they allow HTML rendering)
    protected function sanitizeTemplate(): void
    {
        $template = $this->configuration_template;

        if (isset($template['custom_fields']) && is_array($template['custom_fields'])) {
            foreach ($template['custom_fields'] as &$field) {
                if (isset($field['description'])) {
                    $field['description'] = Purify::clean($field['description']);
                }
                if (isset($field['help_text'])) {
                    $field['help_text'] = Purify::clean($field['help_text']);
                }
                if (isset($field['group'])) {
                    $field['group'] = is_string($field['group']) ? mb_trim(Purify::clean($field['group'])) : $field['group'];
                }
            }
            unset($field);

            $this->configuration_template = $template;
        }
    }

    /**
     * Informational and boolean field types are never required. All other fields are required unless marked optional.
     *
     * @param  array<string, mixed>  $field
     */
    public static function isCustomFieldRequired(array $field): bool
    {
        if (in_array($field['field_type'] ?? null, ['author_bio', 'boolean', 'copyable', 'copyable_webhook_url'], true)) {
            return false;
        }

        return ! isset($field['optional']) || $field['optional'] !== true;
    }

    /**
     * Boolean fields default to false unless default is set.
     *
     * @param  array<string, mixed>  $field
     */
    public static function booleanFieldDefault(array $field): bool
    {
        if (! array_key_exists('default', $field) || $field['default'] === null || $field['default'] === '') {
            return false;
        }

        return filter_var($field['default'], FILTER_VALIDATE_BOOLEAN);
    }

    public function hasMissingRequiredConfigurationFields(): bool
    {
        $fields = $this->configuration_template['custom_fields'] ?? null;

        if (! is_array($fields) || $fields === []) {
            return false;
        }

        $configuration = is_array($this->configuration) ? $this->configuration : [];

        return CustomFieldValidator::missingRequired($fields, $configuration) !== [];
    }

    /**
     * Resolve the registered PluginHandler for this plugin's plugin_type, if any.
     *
     * Returns null for 'recipe' and any unregistered types.
     */
    public function handler(): ?PluginHandler
    {
        if (empty($this->plugin_type)) {
            return null;
        }

        return App::make(PluginRegistry::class)->get($this->plugin_type);
    }

    /**
     * Dashboard URL for editing this plugin or recipe.
     */
    public function managementUrl(): ?string
    {
        if ($this->plugin_type === 'recipe') {
            return route('plugins.recipe', $this);
        }

        if (filled($this->plugin_type)) {
            return route('plugins.type-instance', ['type' => $this->plugin_type, 'plugin' => $this]);
        }

        return null;
    }

    /**
     * Timestamp attributes to store after rendering this plugin's image.
     *
     * A polling plugin's `data_payload_updated_at` records when its data was last fetched
     * (set by {@see updateDataPayload()}), so a render leaves it alone: otherwise each render
     * from the stored payload (e.g. for another device whose cached image doesn't match)
     * would mark the data fresh, and it would never be polled again. Other plugins have no
     * fetch, so their render time is what makes the cached image fresh.
     *
     * @return array{data_payload_updated_at?: DateTimeInterface}
     */
    public function renderedAttributes(): array
    {
        if ($this->data_strategy === 'polling' && filled($this->polling_url)) {
            return [];
        }

        return ['data_payload_updated_at' => now()];
    }

    public function isDataStale(): bool
    {
        $handlerStale = $this->handler()?->isDataStale($this);
        if ($handlerStale !== null) {
            return $handlerStale;
        }

        if ($this->runsStaticTransform()) {
            return true;
        }

        if ($this->data_strategy === 'webhook') {
            // Treat as stale if any webhook event has occurred in the past hour
            return $this->data_payload_updated_at && $this->data_payload_updated_at->gt(now()->subHour());
        }
        if (! $this->data_payload_updated_at || ! $this->data_stale_minutes) {
            return true;
        }

        return $this->data_payload_updated_at->addMinutes($this->data_stale_minutes)->isPast();
    }

    /** Bytes reserved below livewire.payload.max_size for other component state in the request. */
    private const int WIRE_HEADROOM_BYTES = 512;

    /** Extra reserve for the recipe form body (markup, views, other properties). */
    private const RECIPE_STATIC_FIELD_RESERVE_BYTES = 1024 * 1024;

    public const WEBHOOK_MERGE_STRATEGY_DEEP_MERGE = 'deep_merge';

    public const WEBHOOK_MERGE_STRATEGY_STREAM = 'stream';

    /** Max pretty-encoded data_payload size for Livewire; null when unlimited. */
    public static function maxDataPayloadBytesForWire(): ?int
    {
        $maxSize = config('livewire.payload.max_size');

        if (! is_int($maxSize) || $maxSize <= 0) {
            return null;
        }

        return max(0, $maxSize - self::WIRE_HEADROOM_BYTES);
    }

    /** Stricter cap for the static JSON field in the recipe editor. */
    public static function maxDataPayloadBytesForRecipeStaticField(): ?int
    {
        $base = self::maxDataPayloadBytesForWire();

        if ($base === null) {
            return null;
        }

        return max(0, $base - self::RECIPE_STATIC_FIELD_RESERVE_BYTES);
    }

    /** Size of JSON as sent on the wire (matches recipe hydration with JSON_PRETTY_PRINT). */
    public static function encodedDataPayloadWireBytes(mixed $payload): int
    {
        return mb_strlen((string) json_encode($payload, JSON_PRETTY_PRINT), '8bit');
    }

    public static function dataPayloadWithinWireLimit(mixed $payload): bool
    {
        $limit = self::maxDataPayloadBytesForWire();

        if ($limit === null) {
            return true;
        }

        return self::encodedDataPayloadWireBytes($payload) <= $limit;
    }

    /** Ensures raw editor JSON and pretty-encoded array both fit the recipe static-field budget. */
    public static function staticDataPayloadWithinWireLimit(string $jsonString, mixed $decoded): bool
    {
        $limit = self::maxDataPayloadBytesForRecipeStaticField();

        if ($limit === null) {
            return true;
        }

        if (mb_strlen($jsonString, '8bit') > $limit) {
            return false;
        }

        return ! is_array($decoded) || self::encodedDataPayloadWireBytes($decoded) <= $limit;
    }

    /** Stored when an incoming payload exceeds the Livewire-safe byte budget. */
    public static function oversizedDataPayloadErrorPayload(): array
    {
        return ['error' => 'Data payload exceeds maximum allowed size'];
    }

    /**
     * Run the recipe's transform on polled data (or the empty static input) once transforms are enabled
     * and the recipe has a transform language (null means no transform).
     * Throws so the caller can fall back to the untransformed payload.
     *
     * @throws TransformException
     */
    private function applyTransform(mixed $payload): mixed
    {
        if (
            ! is_array($payload)
            || blank($this->transform_language)
            || ! TransformService::isEnabled()
            || ! in_array($this->data_strategy, TransformService::strategies(), true)
        ) {
            return $payload;
        }

        return app(TransformService::class)->transform($this, $payload);
    }

    /**
     * Transform the payload and build the attributes to store. A failing transform
     * stores the fallback payload (the untransformed payload by default) and records the error on the plugin.
     *
     * @return array{data_payload: mixed, data_payload_updated_at: DateTimeInterface, transform_error: ?string, transform_failed_at: ?DateTimeInterface}
     */
    private function transformedPayloadAttributes(mixed $rawPayload, mixed $fallbackPayload = null): array
    {
        $transformError = null;

        try {
            $finalPayload = $this->applyTransform($rawPayload);
        } catch (TransformException $e) {
            Log::warning('Transform failed; storing the untransformed payload', ['plugin_id' => $this->id, 'error' => $e->getMessage()]);
            $finalPayload = $fallbackPayload ?? $rawPayload;
            $transformError = mb_substr(mb_trim($e->getMessage()."\n".($e->diagnostics ?? '')), 0, self::MAX_TRANSFORM_ERROR_LENGTH);
        }

        if (! self::dataPayloadWithinWireLimit($finalPayload)) {
            Log::warning("Plugin {$this->id} data_payload exceeded wire size limit; storing error placeholder");
            $finalPayload = self::oversizedDataPayloadErrorPayload();
        }

        return [
            'data_payload' => $finalPayload,
            'data_payload_updated_at' => now(),
            'transform_error' => $transformError,
            'transform_failed_at' => $transformError === null ? null : ($this->transform_failed_at ?? now()),
        ];
    }

    /**
     * A static recipe with a transform runs it on every refresh instead of polling.
     * The transform receives only the `trmnl` context and its output becomes the data payload.
     */
    public function runsStaticTransform(): bool
    {
        return $this->data_strategy === 'static'
            && filled($this->transform_language)
            && TransformService::isEnabled();
    }

    /** Supported TRMNL webhook merge strategies for recipe plugins. */
    public static function webhookMergeStrategies(): array
    {
        return [
            self::WEBHOOK_MERGE_STRATEGY_DEEP_MERGE,
            self::WEBHOOK_MERGE_STRATEGY_STREAM,
        ];
    }

    public static function mergeWebhookPayload(
        mixed $currentPayload,
        mixed $incomingPayload,
        ?string $mergeStrategy = null,
        ?int $streamLimit = null,
    ): mixed {
        return match ($mergeStrategy) {
            null, '' => $incomingPayload,
            self::WEBHOOK_MERGE_STRATEGY_DEEP_MERGE => self::deepMergeWebhookPayload($currentPayload, $incomingPayload),
            self::WEBHOOK_MERGE_STRATEGY_STREAM => self::streamWebhookPayload($currentPayload, $incomingPayload, $streamLimit),
            default => throw new InvalidArgumentException("Unsupported webhook merge strategy [{$mergeStrategy}]"),
        };
    }

    private static function deepMergeWebhookPayload(mixed $currentPayload, mixed $incomingPayload): mixed
    {
        if (! is_array($currentPayload) || ! is_array($incomingPayload)) {
            return $incomingPayload;
        }

        $mergedPayload = $currentPayload;

        foreach ($incomingPayload as $key => $value) {
            if (
                array_key_exists($key, $mergedPayload)
                && self::isAssociativeArray($mergedPayload[$key])
                && self::isAssociativeArray($value)
            ) {
                $mergedPayload[$key] = self::deepMergeWebhookPayload($mergedPayload[$key], $value);

                continue;
            }

            $mergedPayload[$key] = $value;
        }

        return $mergedPayload;
    }

    private static function streamWebhookPayload(mixed $currentPayload, mixed $incomingPayload, ?int $streamLimit): mixed
    {
        if (! is_array($incomingPayload)) {
            return $incomingPayload;
        }

        $mergedPayload = is_array($currentPayload) ? $currentPayload : [];

        foreach ($incomingPayload as $key => $value) {
            if (is_array($value) && array_is_list($value)) {
                $existingValue = $mergedPayload[$key] ?? [];
                $streamedValue = is_array($existingValue) && array_is_list($existingValue)
                    ? [...$existingValue, ...$value]
                    : $value;

                if ($streamLimit !== null) {
                    $streamedValue = array_slice($streamedValue, -$streamLimit);
                }

                $mergedPayload[$key] = $streamedValue;

                continue;
            }

            $mergedPayload[$key] = $value;
        }

        return $mergedPayload;
    }

    private static function isAssociativeArray(mixed $value): bool
    {
        return is_array($value) && ! array_is_list($value);
    }

    /**
     * True only if the URL's host resolves exclusively to public, globally-routable addresses.
     * Used in multi-user mode to keep tenant-controlled polling URLs from reaching the server's
     * own loopback/private network or cloud metadata. Fails closed on unresolvable hosts.
     */
    protected static function pollingHostIsPublic(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (! $host) {
            return false;
        }
        $host = trim($host, '[]');

        $ips = [];
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips[] = $host;
        } else {
            foreach ([DNS_A, DNS_AAAA] as $type) {
                $records = @dns_get_record($host, $type);
                if (is_array($records)) {
                    foreach ($records as $record) {
                        if (! empty($record['ip'])) {
                            $ips[] = $record['ip'];
                        }
                        if (! empty($record['ipv6'])) {
                            $ips[] = $record['ipv6'];
                        }
                    }
                }
            }
        }

        if (empty($ips)) {
            return false;
        }

        foreach ($ips as $ip) {
            // Normalise IPv4-mapped IPv6 (e.g. ::ffff:127.0.0.1) so the private check applies
            if (preg_match('/^::ffff:(\d{1,3}(?:\.\d{1,3}){3})$/i', $ip, $m)) {
                $ip = $m[1];
            }
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
            // CGNAT 100.64.0.0/10 is not covered by FILTER_FLAG_NO_RES_RANGE
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                $long = ip2long($ip);
                if ($long !== false && ($long & 0xffc00000) === (ip2long('100.64.0.0') & 0xffc00000)) {
                    return false;
                }
            }
        }

        return true;
    }

    public function updateDataPayload(): void
    {
        if ($this->runsStaticTransform()) {
            // Keep the last good output when the transform fails.
            $this->update($this->transformedPayloadAttributes([], fallbackPayload: $this->data_payload));

            return;
        }

        if ($this->data_strategy !== 'polling' || ! $this->polling_url) {
            return;
        }

        $pollingResult = $this->fetchPollingResult();

        if ($pollingResult['timed_out'] && $this->canServeCachedPayloadOnTimeout()) {
            Log::warning("Plugin {$this->id} polling timed out; serving cached data payload", [
                'data_payload_updated_at' => $this->data_payload_updated_at->toIso8601String(),
                'data_timeout_cache' => $this->data_timeout_cache,
            ]);

            return;
        }

        $this->update($this->transformedPayloadAttributes($pollingResult['payload']));
    }

    /**
     * Whether a timed-out refresh may keep the stored payload: it must exist and be
     * stale for no longer than `data_timeout_cache` minutes.
     */
    public function canServeCachedPayloadOnTimeout(): bool
    {
        if (! $this->data_timeout_cache || $this->data_payload === null || ! $this->data_payload_updated_at) {
            return false;
        }

        return $this->data_payload_updated_at->copy()
            ->addMinutes((int) $this->data_stale_minutes + $this->data_timeout_cache)
            ->gte(now());
    }

    /**
     * Fetch and parse the polling URLs without transforming or storing the result.
     * One URL yields its parsed response; several yield `IDX_n` keys.
     */
    public function fetchPollingPayload(): mixed
    {
        return $this->fetchPollingResult()['payload'];
    }

    /**
     * Fetch and parse the polling URLs, reporting whether any request timed out.
     *
     * @return array{payload: mixed, timed_out: bool}
     */
    private function fetchPollingResult(): array
    {
        $headers = ['User-Agent' => 'usetrmnl/larapaper', 'Accept' => 'application/json'];

        // resolve headers
        if ($this->polling_header) {
            $resolvedHeader = $this->resolveLiquidVariables($this->polling_header);
            $headerLines = explode("\n", mb_trim($resolvedHeader));
            foreach ($headerLines as $line) {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $headers[mb_trim($parts[0])] = mb_trim($parts[1]);
                }
            }
        }

        // resolve and clean URLs
        $resolvedPollingUrls = $this->resolveLiquidVariables($this->polling_url);
        $urls = array_values(array_filter( // array_values ensures 0, 1, 2...
            array_map(trim(...), explode("\n", $resolvedPollingUrls)),
            filled(...)
        ));

        // In multi-user (restricted) mode a tenant has no code-execution path, so a polling URL
        // must not be usable to reach the server's own network. Drop any URL whose host is not a
        // public address. In single-user mode the fully trusted owner may still poll LAN hosts.
        $restricted = ! UserBladeExecution::allowed();
        if ($restricted) {
            $urls = array_values(array_filter($urls, function (string $url): bool {
                if (self::pollingHostIsPublic($url)) {
                    return true;
                }
                Log::warning("Plugin {$this->id} blocked non-public polling URL: {$url}");

                return false;
            }));
        }

        $resolvedBody = ($this->polling_verb === 'post' && $this->polling_body)
            ? $this->resolveLiquidVariables($this->polling_body)
            : null;
        $contentType = $headers['Content-Type'] ?? 'application/json';

        $isPost = $this->polling_verb === 'post';
        $httpClientTimeout = config('app.http_client_timeout');
        $responses = Http::pool(function (Pool $pool) use ($urls, $headers, $resolvedBody, $contentType, $isPost, $httpClientTimeout, $restricted): array {
            $requests = [];
            foreach ($urls as $url) {
                $request = $pool->withHeaders($headers)->timeout($httpClientTimeout);
                if ($restricted) {
                    // Stop a public host from redirecting into the internal network
                    $request = $request->withoutRedirecting();
                }
                if ($isPost && $resolvedBody !== null) {
                    $request = $request->withBody($resolvedBody, $contentType);
                }
                $requests[] = $isPost ? $request->post($url) : $request->get($url);
            }

            return $requests;
        });

        $combinedResponse = [];
        $timedOut = false;
        foreach ($urls as $index => $url) {
            try {
                $httpResponse = $responses[$index];
                if ($httpResponse instanceof Exception) {
                    throw $httpResponse;
                }
                if ($httpResponse->failed()) {
                    Log::warning("Plugin {$this->id} got HTTP {$httpResponse->status()} from {$url}");
                    $combinedResponse["IDX_{$index}"] = ['error' => 'Failed to fetch data'];

                    continue;
                }

                $response = $this->parseResponse($httpResponse);
                $isSequential = array_keys($response) === range(0, count($response) - 1);
                $combinedResponse["IDX_{$index}"] = $isSequential ? ['data' => $response] : $response;
            } catch (Exception $e) {
                Log::warning("Plugin {$this->id} failed to fetch/parse {$url}: ".$e->getMessage());
                $combinedResponse["IDX_{$index}"] = ['error' => 'Failed to fetch data'];
                $timedOut = $timedOut || self::isTimeoutException($e);
            }
        }

        return [
            // unwrap IDX_0 if only one URL
            'payload' => (count($urls) === 1) ? reset($combinedResponse) : $combinedResponse,
            'timed_out' => $timedOut,
        ];
    }

    /**
     * Laravel wraps Guzzle timeout exceptions from the HTTP client.
     */
    private static function isTimeoutException(Exception $exception): bool
    {
        $guzzleException = $exception instanceof ConnectionException ? $exception->getPrevious() : null;

        return $guzzleException instanceof ConnectTimeoutException
            || $guzzleException instanceof NetworkTimeoutException
            || $guzzleException instanceof ResponseTimeoutException;
    }

    private function parseResponse(Response $httpResponse): array
    {
        $parsers = app(ResponseParserRegistry::class)->getParsers();

        foreach ($parsers as $parser) {
            $parserName = class_basename($parser);

            try {
                $result = $parser->parse($httpResponse);

                if ($result !== null) {
                    return $result;
                }
            } catch (Exception $e) {
                Log::warning("Failed to parse {$parserName} response: ".$e->getMessage());
            }
        }

        return ['error' => 'Failed to parse response'];
    }

    /**
     * Apply Liquid template replacements (converts 'with' syntax to comma syntax)
     *
     * @deprecated Only used by the previous Liquid renderer; remove with it.
     */
    private function applyLiquidReplacements(string $template): string
    {

        $replacements = [];

        // Apply basic replacements
        $template = str_replace(array_keys($replacements), array_values($replacements), $template);

        // Convert l_date formats from strftime to PHP date tokens.
        $template = $this->convertDateFormats($template);

        // Convert {% render "template" with %} syntax to {% render "template", %} syntax
        $template = preg_replace(
            '/{%\s*render\s+([^}]+?)\s+with\s+/i',
            '{% render $1, ',
            $template
        );

        // Convert for loops with filters to use temporary variables
        // This handles: {% for item in collection | filter: "key", "value" %}
        // Converts to: {% assign temp_filtered = collection | filter: "key", "value" %}{% for item in temp_filtered %}
        $template = preg_replace_callback(
            '/{%\s*for\s+(\w+)\s+in\s+([^|%}]+)\s*\|\s*([^%}]+)%}/',
            function (array $matches): string {
                $variableName = mb_trim($matches[1]);
                $collection = mb_trim($matches[2]);
                $filter = mb_trim($matches[3]);
                $tempVarName = '_temp_'.uniqid();

                return "{% assign {$tempVarName} = {$collection} | {$filter} %}{% for {$variableName} in {$tempVarName} %}";
            },
            (string) $template
        );

        return $template;
    }

    /**
     * Convert l_date formats from strftime to PHP date tokens.
     *
     * The built-in date filter speaks strftime natively. l_date still formats with Carbon.
     *
     * @deprecated Only used by the previous Liquid renderer; remove with it.
     */
    private function convertDateFormats(string $template): string
    {
        $template = preg_replace_callback(
            '/l_date:\s*(["\'])([^"\']+)\1/',
            function (array $matches): string {
                $quote = $matches[1];
                $format = $matches[2];
                $convertedFormat = \App\Liquid\Utils\ExpressionUtils::strftimeToPhpFormat($format);

                return 'l_date: '.$quote.$convertedFormat.$quote;
            },
            (string) $template
        );

        return $template;
    }

    /**
     * Check if a template contains a Liquid for loop pattern
     *
     * @param  string  $template  The template string to check
     * @return bool True if the template contains a for loop pattern
     */
    private function containsLiquidForLoop(string $template): bool
    {
        return preg_match('/{%-?\s*for\s+/i', $template) === 1;
    }

    /**
     * Resolve Liquid variables in a template string using the Liquid template engine
     *
     * Uses the external trmnl-liquid renderer when:
     * - preferred_renderer is 'trmnl-liquid'
     * - External renderer is enabled in config
     * - Template contains a Liquid for loop pattern
     *
     * Otherwise uses the internal PHP-based Liquid renderer.
     *
     * @param  string  $template  The template string containing Liquid variables
     * @return string The resolved template with variables replaced with their values
     *
     * @throws LiquidException
     * @throws Exception
     */
    public function resolveLiquidVariables(string $template): string
    {
        // Get configuration variables - make them available at root level.
        // Liquid templates compare boolean settings to the strings "true" and "false".
        $variables = $this->configurationForLiquid();
        $variables['trmnl'] = $this->trmnlContext();

        // Check if external renderer should be used
        $useExternalRenderer = $this->preferred_renderer === 'trmnl-liquid'
            && config('services.trmnl.liquid_enabled')
            && $this->containsLiquidForLoop($template);

        if ($useExternalRenderer) {
            // Use external Ruby liquid renderer
            return $this->renderWithExternalLiquidRenderer($template, $variables);
        }

        // Use the Liquid template engine to resolve variables
        $environment = PluginLiquidEnvironment::make();
        if (! PluginLiquidEnvironment::usesTrmnlLiquidPackage()) {
            $environment->filterRegistry->register(StandardFilters::class);
        }
        $liquidTemplate = $environment->parseString($template);
        $context = $environment->newRenderContext(data: $variables);

        return $liquidTemplate->render($context);
    }

    /**
     * Render template using the external trmnl-liquid-cli (0.3.0+) renderer.
     *
     * Markup and context are written to temporary files and passed by path, so large
     * payloads don't run into the OS argument size limit. Success is decided by the
     * exit code only, since stderr may contain harmless runtime notices.
     *
     * @param  string  $template  The liquid template string
     * @param  array<string, mixed>  $context  The render context data
     * @return string The rendered HTML
     *
     * @throws Exception
     */
    private function renderWithExternalLiquidRenderer(string $template, array $context): string
    {
        $liquidPath = config('services.trmnl.liquid_path');

        if (empty($liquidPath)) {
            throw new Exception('External liquid renderer path is not configured');
        }

        try {
            // The renderer requires a JSON object; an empty array would encode to [].
            $jsonContext = json_encode(
                $context === [] ? new stdClass : $context,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            );
        } catch (JsonException $e) {
            throw new Exception('Failed to encode render context as JSON: '.$e->getMessage(), previous: $e);
        }

        $markupFile = tempnam(sys_get_temp_dir(), 'trmnl-markup-');
        $contextFile = tempnam(sys_get_temp_dir(), 'trmnl-context-');

        try {
            if ($markupFile === false || $contextFile === false
                || file_put_contents($markupFile, $template) === false
                || file_put_contents($contextFile, $jsonContext) === false) {
                throw new Exception('Failed to write temporary files for external liquid renderer');
            }

            $process = Process::run([
                $liquidPath,
                '--markup-file',
                $markupFile,
                '--context-file',
                $contextFile,
            ]);
        } finally {
            foreach ([$markupFile, $contextFile] as $file) {
                if ($file !== false && file_exists($file)) {
                    unlink($file);
                }
            }
        }

        if (! $process->successful()) {
            $errorOutput = $process->errorOutput() ?: $process->output();
            throw new Exception('External liquid renderer failed: '.$errorOutput);
        }

        return $process->output();
    }

    /**
     * `trmnl` context passed to transforms. No device is bound while data is transformed,
     * and system/sensor values are render-time only.
     *
     * @return array<string, mixed>
     */
    public function transformContext(): array
    {
        $context = $this->trmnlContext();
        unset($context['system'], $context['sensors']);

        return $context;
    }

    /**
     * Copy configuration for Liquid, with boolean values as "true" and "false".
     *
     * Stored configuration stays boolean so Blade can compare with === true.
     * TRMNL Liquid templates compare those same settings as strings.
     *
     * @return array<string, mixed>
     */
    private function configurationForLiquid(): array
    {
        $configuration = is_array($this->configuration) ? $this->configuration : [];

        foreach ($configuration as $key => $value) {
            if (is_bool($value)) {
                $configuration[$key] = $value ? 'true' : 'false';
            }
        }

        return $configuration;
    }

    /**
     * TRMNL template variables shared by Liquid, Blade, and view rendering.
     *
     * @param  array<string, mixed>|LiquidConfiguration|null  $customFieldValues
     * @return array<string, mixed>
     */
    private function trmnlContext(?Device $device = null, array|LiquidConfiguration|null $customFieldValues = null): array
    {
        $timezone = $this->user->timezone ?? config('app.timezone');
        $utcOffset = (string) Carbon::now($timezone)->getOffset();

        return [
            'system' => [
                'timestamp_utc' => now()->utc()->timestamp,
            ],
            'user' => [
                'utc_offset' => $utcOffset,
                'name' => $this->user->name ?? 'Unknown User',
                'locale' => 'en',
                'time_zone_iana' => $timezone,
            ],
            'device' => [
                'friendly_id' => $device?->friendly_id,
                'percent_charged' => $device?->battery_percent,
                'wifi_strength' => $device?->wifi_strength,
                'height' => $device?->height,
                'width' => $device?->width,
                'model' => $device?->deviceModel?->name,
                'bit_depth' => $device?->deviceModel?->bit_depth,
                'refresh_interval_seconds' => $device === null ? null : (int) $device->default_refresh_interval,
                'sleep_mode_enabled' => $device?->sleep_mode_enabled,
                'sleep_start_time' => $device?->sleepStartMinutes(),
                'sleep_end_time' => $device?->sleepEndMinutes(),
            ],
            'sensors' => $device ? $device->sensorContext() : ['latest' => [], 'all' => []],
            'plugin_settings' => [
                'instance_name' => $this->name,
                'strategy' => $this->data_strategy,
                'dark_mode' => $this->dark_mode ? 'yes' : 'no',
                'no_screen_padding' => $this->no_bleed ? 'yes' : 'no',
                'polling_headers' => $this->polling_header,
                'polling_url' => $this->polling_url,
                'custom_fields_values' => $customFieldValues ?? (is_array($this->configuration) ? $this->configuration : []),
                'refresh_interval_minutes' => $this->data_stale_minutes === null ? null : (int) $this->data_stale_minutes,
                'data_fetched_utc' => $this->data_payload_updated_at?->getTimestamp(),
            ],
        ];
    }

    /**
     * Render the plugin's markup
     *
     * @param  TextScaleLevel|null  $textScaleLevel  Text scale of the playlist item being rendered (standalone screens only).
     *
     * @throws LiquidException
     */
    public function render(string $size = 'full', bool $standalone = true, ?Device $device = null, ?TextScaleLevel $textScaleLevel = null): string
    {
        if ($this->plugin_type !== 'recipe') {
            throw new InvalidArgumentException('Render method is only applicable for recipe plugins.');
        }

        $markup = $this->getMarkupForSize($size);

        if ($markup) {
            $renderedContent = '';

            if ($this->markup_language === 'liquid') {
                $liquidConfiguration = new LiquidConfiguration($this->configurationForLiquid());
                $context = [
                    'size' => $size,
                    'data' => $this->data_payload,
                    'config' => $liquidConfiguration,
                    ...(is_array($this->data_payload) ? $this->data_payload : []),
                    'trmnl' => $this->trmnlContext($device, $liquidConfiguration),
                ];

                // Check if external renderer should be used
                if ($this->preferred_renderer === 'trmnl-liquid' && config('services.trmnl.liquid_enabled')) {
                    // Use external Ruby renderer - pass raw template without preprocessing
                    $renderedContent = $this->renderWithExternalLiquidRenderer($markup, $context);
                } else {
                    $environment = PluginLiquidEnvironment::make();

                    $processedMarkup = $this->prepareLiquidMarkup($markup);

                    $template = $environment->parseString($processedMarkup);
                    $liquidContext = $environment->newRenderContext(data: $context);
                    $renderedContent = $template->render($liquidContext);
                }
            } else {
                if (! UserBladeExecution::allowed()) {
                    throw new InvalidArgumentException(UserBladeExecution::DISABLED_MESSAGE);
                }

                $renderedContent = Blade::render($markup, [
                    'size' => $size,
                    'data' => $this->data_payload,
                    'config' => $this->configuration ?? [],
                    'trmnl' => $this->trmnlContext($device),
                ]);
            }

            $renderedContent = $this->wrapInView($this->neutralizeLegacyViewWrappers($renderedContent), $size);

            if ($standalone) {
                if ($size === 'full') {
                    return view('trmnl-layouts.single', [
                        'colorDepth' => $device?->colorDepth(),
                        'deviceVariant' => $device?->deviceModel->css_name ?? $device?->deviceVariant() ?? 'og',
                        'noBleed' => $this->no_bleed,
                        'darkMode' => $this->dark_mode,
                        'scaleLevel' => $device?->scaleLevel(),
                        'textScaleLevel' => $textScaleLevel?->value,
                        'paletteClass' => $device?->paletteClass(),
                        'cssVariables' => $device?->deviceModel?->css_variables,
                        'frameworkVersion' => $this->resolvedFrameworkVersion(),
                        'slot' => $renderedContent,
                    ])->render();
                }

                return view('trmnl-layouts.mashup', [
                    'mashupLayout' => $this->getPreviewMashupLayoutForSize($size),
                    'colorDepth' => $device?->colorDepth(),
                    'deviceVariant' => $device?->deviceModel->css_name ?? $device?->deviceVariant() ?? 'og',
                    'darkMode' => $this->dark_mode,
                    'scaleLevel' => $device?->scaleLevel(),
                    'textScaleLevel' => $textScaleLevel?->value,
                    'paletteClass' => $device?->paletteClass(),
                    'cssVariables' => $device?->deviceModel?->css_variables,
                    'frameworkVersion' => $this->resolvedFrameworkVersion(),
                    'slot' => $renderedContent,
                ])->render();

            }

            return $renderedContent;
        }

        if ($this->render_markup_view) {
            $renderedView = view($this->render_markup_view, [
                'size' => $size,
                'data' => $this->data_payload,
                'config' => $this->configuration ?? [],
                'trmnl' => $this->trmnlContext($device),
            ])->render();

            $renderedView = $this->wrapInView($this->neutralizeLegacyViewWrappers($renderedView), $size);

            if ($standalone) {
                if ($size === 'full') {
                    return view('trmnl-layouts.single', [
                        'colorDepth' => $device?->colorDepth(),
                        'deviceVariant' => $device?->deviceModel->css_name ?? $device?->deviceVariant() ?? 'og',
                        'noBleed' => $this->no_bleed,
                        'darkMode' => $this->dark_mode,
                        'scaleLevel' => $device?->scaleLevel(),
                        'textScaleLevel' => $textScaleLevel?->value,
                        'paletteClass' => $device?->paletteClass(),
                        'cssVariables' => $device?->deviceModel?->css_variables,
                        'frameworkVersion' => $this->resolvedFrameworkVersion(),
                        'slot' => $renderedView,
                    ])->render();
                }

                return view('trmnl-layouts.mashup', [
                    'mashupLayout' => $this->getPreviewMashupLayoutForSize($size),
                    'colorDepth' => $device?->colorDepth(),
                    'deviceVariant' => $device?->deviceModel->css_name ?? $device?->deviceVariant() ?? 'og',
                    'darkMode' => $this->dark_mode,
                    'scaleLevel' => $device?->scaleLevel(),
                    'textScaleLevel' => $textScaleLevel?->value,
                    'paletteClass' => $device?->paletteClass(),
                    'cssVariables' => $device?->deviceModel?->css_variables,
                    'frameworkVersion' => $this->resolvedFrameworkVersion(),
                    'slot' => $renderedView,
                ])->render();
            }

            return $renderedView;
        }

        return '<p>No render markup yet defined for this plugin.</p>';
    }

    /**
     * Get a configuration value by key
     */
    public function getConfiguration(string $key, $default = null)
    {
        return $this->configuration[$key] ?? $default;
    }

    /**
     * Wrap rendered recipe output (Liquid or Blade) in the framework view container for the given size.
     */
    private function wrapInView(string $html, string $size): string
    {
        return '<div class="view view--'.$size.'">'."\n".$html."\n".'</div>';
    }

    /**
     * Neutralize legacy `view view--*` wrappers in user markup, since the view container is added at render time.
     *
     * The `view` and `view--*` classes are removed and the element is rendered with `display: contents`,
     * so its children behave as direct children of the render-time view container.
     */
    private function neutralizeLegacyViewWrappers(string $html): string
    {
        $container = HTMLDocument::createEmpty()->createElement('div');
        $container->innerHTML = $html;

        $legacyViews = $container->querySelectorAll('.view');

        if ($legacyViews->length === 0) {
            return $html;
        }

        foreach ($legacyViews as $legacyView) {
            $viewClasses = array_filter(
                iterator_to_array($legacyView->classList),
                fn (string $class): bool => $class === 'view' || str_starts_with($class, 'view--')
            );

            $legacyView->classList->remove(...$viewClasses);
            $legacyView->setAttribute('style', mb_rtrim('display: contents; '.$legacyView->getAttribute('style'), '; '));
        }

        return $container->innerHTML;
    }

    public function prepareLiquidMarkup(string $markup): string
    {
        return PluginLiquidEnvironment::usesTrmnlLiquidPackage()
            ? $markup
            : $this->applyLiquidReplacements($markup);
    }

    /**
     * Get the appropriate markup for a given size, including shared prepending logic
     *
     * Empty size markup falls back to the full markup. When only shared markup exists, it is rendered on its own.
     *
     * @param  string  $size  The layout size (full, half_horizontal, half_vertical, quadrant)
     * @return string|null The shared and size markup joined, or null if neither exists
     */
    public function getMarkupForSize(string $size): ?string
    {
        $parts = $this->getMarkupPartsForSize($size);

        return $parts === [] ? null : implode("\n", $parts);
    }

    /**
     * Get the filled markup parts for a size, in render order: shared first, then the layout the size resolves to.
     *
     * @return array<string, string> Keyed by layout name (shared, full, half_horizontal, half_vertical, quadrant).
     */
    public function getMarkupPartsForSize(string $size): array
    {
        $sizeSpecificMarkup = match ($size) {
            'half_horizontal' => $this->render_markup_half_horizontal,
            'half_vertical' => $this->render_markup_half_vertical,
            'quadrant' => $this->render_markup_quadrant,
            default => null,
        };

        $parts = ['shared' => $this->render_markup_shared];

        if (filled($sizeSpecificMarkup)) {
            $parts[$size] = $sizeSpecificMarkup;
        } else {
            $parts['full'] = $this->render_markup;
        }

        return array_filter($parts, fn (?string $part): bool => filled($part));
    }

    public function getPreviewMashupLayoutForSize(string $size): string
    {
        return match ($size) {
            'half_vertical' => '1Lx1R',
            'quadrant' => '2x2',
            default => '1Tx1B',
        };
    }

    /**
     * Issue a new uuid. Webhook and alias URLs are built from it, so the old URLs stop working.
     */
    public function rotateUuid(): void
    {
        $this->update(['uuid' => (string) Str::uuid()]);
    }

    /**
     * Duplicate the plugin, copying all attributes and handling render_markup_view
     *
     * @param  int|null  $userId  Optional user ID for the duplicate. If not provided, uses the original plugin's user_id.
     * @return Plugin The newly created duplicate plugin
     */
    public function duplicate(?int $userId = null): self
    {
        // Get all attributes except id and uuid
        // Use toArray() to get cast values (respects JSON casts)
        $attributes = $this->toArray();
        unset($attributes['id'], $attributes['uuid'], $attributes['trmnlp_id'], $attributes['transform_error'], $attributes['transform_failed_at']);

        // Handle render_markup_view - copy file content to render_markup
        if ($this->render_markup_view) {
            try {
                $basePath = resource_path('views/'.str_replace('.', '/', $this->render_markup_view));
                $paths = [
                    $basePath.'.blade.php',
                    $basePath.'.liquid',
                ];

                $fileContent = null;
                $markupLanguage = null;
                foreach ($paths as $path) {
                    if (file_exists($path)) {
                        $fileContent = file_get_contents($path);
                        // Determine markup language based on file extension
                        $markupLanguage = str_ends_with($path, '.liquid') ? 'liquid' : 'blade';
                        break;
                    }
                }

                if ($fileContent !== null) {
                    $attributes['render_markup'] = $fileContent;
                    $attributes['markup_language'] = $markupLanguage;
                    $attributes['render_markup_view'] = null;
                } else {
                    // File doesn't exist, remove the view reference
                    $attributes['render_markup_view'] = null;
                }
            } catch (Exception) {
                // If file reading fails, remove the view reference
                $attributes['render_markup_view'] = null;
            }
        }

        // Append "_copy" to the name
        $attributes['name'] = $this->name.'_copy';

        // Set user_id - use provided userId or fall back to original plugin's user_id
        $attributes['user_id'] = $userId ?? $this->user_id;

        // Create and return the new plugin
        return self::create($attributes);
    }
}
