<?php

namespace App\Models;

use App\Enums\ScaleLevel;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * @property-read DeviceModel|null $deviceModel
 * @property-read DevicePalette|null $palette
 * @property-read User|null $user
 * @property-read Device|null $mirrorDevice
 * @property-read bool $update_firmware
 * @property ScaleLevel|null $scale_level
 */
class Device extends Model
{
    use HasFactory;

    public const MAX_PAUSE_DAYS = 30;

    public const MAX_PAUSE_REFRESH_SECONDS = 86400; // 24 hours

    public const DEFAULT_SLEEP_MODE_FROM = '22:00';

    public const DEFAULT_SLEEP_MODE_TO = '06:00';

    protected $guarded = ['id'];

    /**
     * Set the MAC address attribute, normalizing to uppercase.
     */
    public function setMacAddressAttribute(?string $value): void
    {
        $this->attributes['mac_address'] = $value ? mb_strtoupper($value) : null;
    }

    protected $casts = [
        'last_battery_charging' => 'boolean',
        'last_usb_connected' => 'boolean',
        'battery_notification_sent' => 'boolean',
        'proxy_cloud' => 'boolean',
        'last_log_request' => 'json',
        'proxy_cloud_response' => 'json',
        'width' => 'integer',
        'height' => 'integer',
        'rotate' => 'integer',
        'last_refreshed_at' => 'datetime',
        'sleep_mode_enabled' => 'boolean',
        'sleep_mode_from' => 'datetime:H:i',
        'sleep_mode_to' => 'datetime:H:i',
        'special_function' => 'string',
        'pause_until' => 'datetime',
        'maximum_compatibility' => 'boolean',
        'scale_level' => ScaleLevel::class,
    ];

    public function getBatteryPercentAttribute(): int|float
    {
        $volts = $this->last_battery_voltage;

        // Define min and max voltage for Li-ion battery (3.0V empty, 4.2V full)
        $min_volt = 3.0;
        $max_volt = 4.2;

        // Ensure the voltage is within range
        if ($volts <= $min_volt) {
            return 0;
        }
        if ($volts >= $max_volt) {
            return 100;
        }

        // Calculate percentage
        $percent = (($volts - $min_volt) / ($max_volt - $min_volt)) * 100;

        return round($percent);
    }

    public function getPreviewRotationAttribute(): int
    {
        $rotation = $this->deviceModel instanceof DeviceModel
            ? $this->deviceModel->rotation
            : null;

        return (360 - ($rotation ?? ($this->rotate ?? 0))) % 360;
    }

    /**
     * Calculate battery voltage from percentage
     *
     * @param  int  $percent  Battery percentage (0-100)
     * @return float Calculated voltage
     */
    public function calculateVoltageFromPercent(int $percent): float
    {
        // Define min and max voltage for Li-ion battery (3.0V empty, 4.2V full)
        $min_volt = 3.0;
        $max_volt = 4.2;

        // Ensure the percentage is within range
        if ($percent <= 0) {
            return $min_volt;
        }
        if ($percent >= 100) {
            return $max_volt;
        }

        // Calculate voltage
        $voltage = $min_volt + (($percent / 100) * ($max_volt - $min_volt));

        return round($voltage, 2);
    }

    public function getWifiStrengthAttribute(): int
    {
        $rssi = $this->last_rssi_level;
        if ($rssi >= 0) {
            return 0; // No signal (0 bars)
        }
        if ($rssi <= -80) {
            return 1; // Weak signal (1 bar)
        }
        if ($rssi <= -60) {
            return 2; // Moderate signal (2 bars)
        }

        return 3; // Strong signal (3 bars)

    }

    public function getUpdateFirmwareAttribute(): bool
    {
        if ($this->firmware_target !== null) {
            return $this->firmware_update_path !== null;
        }

        if ($this->update_firmware_id) {
            return true;
        }

        return (bool) ($this->proxy_cloud_response['update_firmware'] ?? false);
    }

    public function getFirmwareUrlAttribute(): ?string
    {
        if ($this->firmware_target !== null) {
            return $this->firmware_update_path ? Storage::disk('public')->url($this->firmware_update_path) : null;
        }

        if ($this->update_firmware_id) {
            $firmware = Firmware::find($this->update_firmware_id);
            if ($firmware) {
                if ($firmware->storage_location) {
                    return Storage::disk('public')->url($firmware->storage_location);
                }

                return $firmware->url;
            }
        }

        if ($firmwareUrl = $this->proxy_cloud_response['firmware_url'] ?? null) {
            return $firmwareUrl;
        }

        return null;
    }

    public function resetUpdateFirmwareFlag(): void
    {
        if ($this->firmware_target !== null) {
            $this->newQuery()->whereKey($this->id)
                ->where('firmware_target', $this->firmware_target)
                ->where('firmware_update_path', $this->firmware_update_path)
                ->update(['firmware_update_path' => null]);
            $this->firmware_update_path = null;
            $this->syncOriginalAttribute('firmware_update_path');

            return;
        }

        if ($this->proxy_cloud_response) {
            $this->proxy_cloud_response = array_merge($this->proxy_cloud_response, ['update_firmware' => false]);
            $this->save();
        }
        if ($this->update_firmware_id) {
            $this->update_firmware_id = null;
            $this->save();
        }
    }

    /**
     * @return HasMany<Playlist, $this>
     */
    public function playlists(): HasMany
    {
        return $this->hasMany(Playlist::class);
    }

    public function getNextPlaylistItem(): ?PlaylistItem
    {
        // Get all active playlists
        /** @var \Illuminate\Support\Collection|Playlist[] $playlists */
        $playlists = $this->playlists()
            ->where('is_active', true)
            ->get()
            ->sortByDesc(fn (Playlist $playlist): int => $playlist->getPlaylistConstraintRating());

        // Find the first active playlist with an available item
        foreach ($playlists as $playlist) {
            if ($playlist->isActiveNow()) {
                $nextItem = $playlist->getNextPlaylistItem();
                if ($nextItem) {
                    return $nextItem;
                }
            }
        }

        return null;
    }

    /**
     * @return BelongsTo<Playlist, $this>
     */
    public function playlist(): BelongsTo
    {
        return $this->belongsTo(Playlist::class);
    }

    /**
     * @return BelongsTo<Device, $this>
     */
    public function mirrorDevice(): BelongsTo
    {
        return $this->belongsTo(self::class, 'mirror_device_id');
    }

    /**
     * @return BelongsTo<Firmware, $this>
     */
    public function updateFirmware(): BelongsTo
    {
        return $this->belongsTo(Firmware::class, 'update_firmware_id');
    }

    /**
     * @return BelongsTo<Plugin, $this>
     */
    public function sleepPlugin(): BelongsTo
    {
        return $this->belongsTo(Plugin::class, 'sleep_plugin_id');
    }

    /**
     * @return BelongsTo<Plugin, $this>
     */
    public function pausePlugin(): BelongsTo
    {
        return $this->belongsTo(Plugin::class, 'pause_plugin_id');
    }

    /**
     * @return BelongsTo<DeviceModel, $this>
     */
    public function deviceModel(): BelongsTo
    {
        return $this->belongsTo(DeviceModel::class);
    }

    /**
     * @return BelongsTo<DevicePalette, $this>
     */
    public function palette(): BelongsTo
    {
        return $this->belongsTo(DevicePalette::class, 'palette_id');
    }

    /**
     * Get the color depth string (e.g., "4bit") for the associated device model.
     */
    public function colorDepth(): ?string
    {
        return $this->deviceModel?->color_depth;
    }

    /**
     * Get the scale level (e.g., large/xlarge/xxlarge): the device's own, else the one its device model derives from its width.
     */
    public function scaleLevel(): ?string
    {
        return $this->scale_level->value ?? $this->deviceModel?->scale_level;
    }

    /**
     * Framework CSS class for this device's palette, or the model palette when the device has none.
     */
    public function paletteClass(): ?string
    {
        $palette = $this->palette ?? $this->deviceModel?->palette;

        return $palette?->frameworkClass();
    }

    /**
     * Get the device variant name, defaulting to 'og' if not available.
     */
    public function deviceVariant(): string
    {
        return $this->deviceModel->name ?? 'og';
    }

    public function logs(): HasMany
    {
        return $this->hasMany(DeviceLog::class);
    }

    public function sensors(): HasMany
    {
        return $this->hasMany(DeviceSensor::class);
    }

    /**
     * Build a simple context array for sensor data, suitable for Blade and Liquid.
     *
     * @return array{
     *     latest: array<string, array<string, mixed>>,
     *     all: array<int, array<string, mixed>>
     * }
     */
    public function sensorContext(): array
    {
        /** @var \App\Services\DeviceSensorService $service */
        $service = app(\App\Services\DeviceSensorService::class);

        return [
            'latest' => $service->latestPerKind($this),
            'all' => $service->recentHistory($this),
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sleepStartMinutes(): ?int
    {
        return $this->minutesSinceMidnight($this->sleep_mode_from);
    }

    public function sleepEndMinutes(): ?int
    {
        return $this->minutesSinceMidnight($this->sleep_mode_to);
    }

    public function isSleepModeActive(?DateTimeInterface $now = null): bool
    {
        if (! $this->sleep_mode_enabled || ! $this->sleep_mode_from || ! $this->sleep_mode_to) {
            return false;
        }

        $timezone = $this->user instanceof User
            ? $this->user->preferredTimezone()
            : config('app.timezone');
        $localNow = ($now instanceof DateTimeInterface ? Carbon::instance($now) : now())->timezone($timezone);

        $from = $localNow->copy()->setTimeFrom($this->sleep_mode_from);
        $to = $localNow->copy()->setTimeFrom($this->sleep_mode_to);

        // Handle overnight ranges (e.g. 22:00 to 07:00): same pattern as Playlist::isActiveNow()
        if ($from > $to) {
            return $localNow->gte($from) || $localNow->lte($to);
        }

        return $localNow->between($from, $to);
    }

    public function getSleepModeEndsInSeconds(?DateTimeInterface $now = null): ?int
    {
        if (! $this->sleep_mode_enabled || ! $this->sleep_mode_from || ! $this->sleep_mode_to) {
            return null;
        }

        $timezone = $this->user instanceof User
            ? $this->user->preferredTimezone()
            : config('app.timezone');
        $nowCarbon = $now instanceof DateTimeInterface ? Carbon::instance($now) : now();
        $localNow = $nowCarbon->copy()->timezone($timezone);

        $from = $localNow->copy()->setTimeFrom($this->sleep_mode_from);
        $to = $localNow->copy()->setTimeFrom($this->sleep_mode_to);

        if ($from < $to) {
            return $localNow->between($from, $to) ? (int) $localNow->diffInSeconds($to, false) : null;
        }

        if ($localNow->gte($from)) {
            return (int) $localNow->diffInSeconds($to->copy()->addDay(), false);
        }

        if ($localNow->lte($to)) {
            return (int) $localNow->diffInSeconds($to, false);
        }

        return null;
    }

    public function isPauseActive(): bool
    {
        return $this->pause_until && $this->pause_until->isFuture();
    }

    public function usesTouchBar(): bool
    {
        return $this->deviceModel?->name === 'v2';
    }

    public static function generateFriendlyId(): string
    {
        return self::generateUniqueValue('friendly_id', 6);
    }

    public static function generateApiKey(): string
    {
        return self::generateUniqueValue('api_key', 22);
    }

    private function minutesSinceMidnight(?DateTimeInterface $time): ?int
    {
        if (! $time instanceof DateTimeInterface) {
            return null;
        }

        return (int) $time->format('G') * 60 + (int) $time->format('i');
    }

    private static function generateUniqueValue(string $column, int $length): string
    {
        do {
            $value = Str::random($length);
        } while (self::query()->where($column, $value)->exists());

        return $value;
    }
}
