<?php

namespace App\Support;

use DateTimeImmutable;
use InvalidArgumentException;

class CustomFieldValidator
{
    /**
     * Field types that only display information and never hold a configuration value.
     *
     * @var list<string>
     */
    public const DISPLAY_ONLY_FIELD_TYPES = ['author_bio', 'copyable', 'copyable_webhook_url'];

    /**
     * Validate and coerce configuration input against the template's custom fields.
     * A null, empty string or empty array value clears the field (returned as null).
     *
     * @param  array<int, mixed>  $fields
     * @param  array<array-key, mixed>  $input
     * @return array{values: array<string, mixed>, errors: array<string, string>}
     */
    public static function normalize(array $fields, array $input): array
    {
        $fieldsByKey = self::fieldsByKey($fields);
        $values = [];
        $errors = [];

        foreach ($input as $key => $value) {
            $key = (string) $key;
            $field = $fieldsByKey[$key] ?? null;

            if ($field === null) {
                $errors[$key] = 'Unknown configuration field. Valid keys: '.implode(', ', array_keys(self::settableFields($fieldsByKey))).'.';

                continue;
            }

            if (in_array($field['field_type'] ?? null, self::DISPLAY_ONLY_FIELD_TYPES, true)) {
                $errors[$key] = 'This field is informational and cannot be set.';

                continue;
            }

            if (in_array($value, [null, '', []], true)) {
                $values[$key] = null;

                continue;
            }

            try {
                $values[$key] = self::normalizeValue($field, $value);
            } catch (InvalidArgumentException $exception) {
                $errors[$key] = $exception->getMessage();
            }
        }

        return ['values' => $values, 'errors' => $errors];
    }

    /**
     * Merge normalized values into an existing configuration. Null values remove the key.
     *
     * @param  array<string, mixed>  $configuration
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function merge(array $configuration, array $values): array
    {
        foreach ($values as $key => $value) {
            if ($value === null) {
                unset($configuration[$key]);

                continue;
            }

            $configuration[$key] = $value;
        }

        return $configuration;
    }

    /**
     * Required fields (including conditionally required ones) that have no value and no default.
     *
     * @param  array<int, mixed>  $fields
     * @param  array<string, mixed>  $configuration
     * @return list<array<string, mixed>>
     */
    public static function missingRequired(array $fields, array $configuration): array
    {
        $missing = [];

        foreach ($fields as $field) {
            if (! is_array($field) || ! CustomFieldConditions::isRequired($field, $fields, $configuration)) {
                continue;
            }

            $fieldKey = CustomFieldConditions::fieldKey($field);

            if ($fieldKey === null) {
                continue;
            }

            if (in_array($configuration[$fieldKey] ?? null, [null, '', []], true) && ! isset($field['default'])) {
                $missing[] = $field;
            }
        }

        return $missing;
    }

    /**
     * Describe a field for an agent or API consumer.
     *
     * @param  array<string, mixed>  $field
     * @param  array<int, mixed>  $fields
     * @param  array<string, mixed>  $configuration
     * @return array<string, mixed>
     */
    public static function describeField(array $field, array $fields, array $configuration): array
    {
        $description = array_filter([
            'keyname' => CustomFieldConditions::fieldKey($field),
            'name' => $field['name'] ?? null,
            'field_type' => $field['field_type'] ?? null,
            'description' => self::plainText($field['description'] ?? null),
            'help_text' => self::plainText($field['help_text'] ?? null),
            'placeholder' => $field['placeholder'] ?? null,
        ], fn (mixed $value): bool => $value !== null && $value !== '');

        $description['required'] = CustomFieldConditions::isRequired($field, $fields, $configuration);

        if (array_key_exists('default', $field)) {
            $description['default'] = $field['default'];
        }

        if (($field['field_type'] ?? null) === 'select') {
            $description['options'] = self::selectOptions($field);
            $description['multiple'] = ($field['multiple'] ?? false) === true;
        }

        return $description;
    }

    /**
     * Resolve select options the same way the configuration form renders them.
     *
     * @param  array<string, mixed>  $field
     * @return list<array{label: string, value: mixed}>
     */
    public static function selectOptions(array $field): array
    {
        $options = [];

        foreach (is_array($field['options'] ?? null) ? $field['options'] : [] as $option) {
            if (is_array($option)) {
                foreach ($option as $label => $value) {
                    $options[] = ['label' => (string) $label, 'value' => $value];
                }

                continue;
            }

            if (is_scalar($option)) {
                $options[] = [
                    'label' => (string) $option,
                    'value' => mb_strtolower(str_replace(' ', '_', (string) $option)),
                ];
            }
        }

        return $options;
    }

    /**
     * @param  array<int, mixed>  $fields
     * @return array<string, array<string, mixed>>
     */
    private static function fieldsByKey(array $fields): array
    {
        $fieldsByKey = [];

        foreach ($fields as $field) {
            if (is_array($field) && ($key = CustomFieldConditions::fieldKey($field)) !== null) {
                $fieldsByKey[$key] = $field;
            }
        }

        return $fieldsByKey;
    }

    /**
     * @param  array<string, array<string, mixed>>  $fieldsByKey
     * @return array<string, array<string, mixed>>
     */
    private static function settableFields(array $fieldsByKey): array
    {
        return array_filter(
            $fieldsByKey,
            fn (array $field): bool => ! in_array($field['field_type'] ?? null, self::DISPLAY_ONLY_FIELD_TYPES, true),
        );
    }

    /**
     * @param  array<string, mixed>  $field
     *
     * @throws InvalidArgumentException
     */
    private static function normalizeValue(array $field, mixed $value): mixed
    {
        return match ($field['field_type'] ?? null) {
            'number' => self::normalizeNumber($value),
            'boolean' => self::normalizeBoolean($value),
            'url' => self::normalizeUrl($value),
            'select' => self::normalizeSelect($field, $value),
            'multi_string' => self::normalizeMultiString($value),
            'code' => self::normalizeCode($value),
            'date' => self::normalizeDateTime($value, 'Y-m-d', 'a date in YYYY-MM-DD format'),
            'time' => self::normalizeDateTime($value, 'H:i', 'a time in HH:MM (24-hour) format'),
            'time_zone' => self::normalizeTimeZone($value),
            'lat_lon' => self::normalizeLatLon($value),
            default => self::normalizeString($value),
        };
    }

    private static function normalizeString(mixed $value): string
    {
        if (! is_scalar($value) || is_bool($value)) {
            throw new InvalidArgumentException('Must be a string.');
        }

        return (string) $value;
    }

    private static function normalizeNumber(mixed $value): int|float
    {
        if (is_bool($value) || ! is_numeric($value)) {
            throw new InvalidArgumentException('Must be a number.');
        }

        return $value + 0;
    }

    private static function normalizeBoolean(mixed $value): bool
    {
        $boolean = is_bool($value) ? $value : (is_scalar($value) ? filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) : null);

        if ($boolean === null) {
            throw new InvalidArgumentException('Must be true or false.');
        }

        return $boolean;
    }

    private static function normalizeUrl(mixed $value): string
    {
        $url = self::normalizeString($value);

        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            throw new InvalidArgumentException('Must be a valid URL.');
        }

        return $url;
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private static function normalizeSelect(array $field, mixed $value): mixed
    {
        $options = self::selectOptions($field);

        if (($field['multiple'] ?? false) === true) {
            $items = is_array($value)
                ? array_values($value)
                : array_values(array_filter(array_map('trim', explode(',', self::normalizeString($value))), fn (string $item): bool => $item !== ''));

            return array_map(fn (mixed $item): mixed => self::matchSelectOption($options, $item), $items);
        }

        return self::matchSelectOption($options, $value);
    }

    /**
     * @param  list<array{label: string, value: mixed}>  $options
     */
    private static function matchSelectOption(array $options, mixed $value): mixed
    {
        $value = self::normalizeString($value);

        if ($options === []) {
            return $value;
        }

        foreach ($options as $option) {
            if ((string) $option['value'] === $value) {
                return $option['value'];
            }
        }

        foreach ($options as $option) {
            if (mb_strtolower($option['label']) === mb_strtolower($value)) {
                return $option['value'];
            }
        }

        $allowed = implode(', ', array_map(fn (array $option): string => (string) $option['value'], $options));

        throw new InvalidArgumentException("Invalid option \"{$value}\". Allowed values: {$allowed}.");
    }

    private static function normalizeMultiString(mixed $value): string
    {
        if (is_array($value)) {
            $items = array_map(function (mixed $item): string {
                $item = self::normalizeString($item);

                if (str_contains($item, ',')) {
                    throw new InvalidArgumentException('Items cannot contain commas.');
                }

                return $item;
            }, array_values($value));
        } else {
            $items = explode(',', self::normalizeString($value));
        }

        return implode(',', array_filter(array_map('trim', $items), fn (string $item): bool => $item !== ''));
    }

    /**
     * @return string|array<array-key, mixed>
     */
    private static function normalizeCode(mixed $value): string|array
    {
        if (is_array($value)) {
            return $value;
        }

        $code = self::normalizeString($value);
        $decoded = json_decode($code, true);

        return json_last_error() === JSON_ERROR_NONE && is_array($decoded) ? $decoded : $code;
    }

    private static function normalizeDateTime(mixed $value, string $format, string $expected): string
    {
        $string = self::normalizeString($value);
        $parsed = DateTimeImmutable::createFromFormat('!'.$format, $string);

        if ($parsed === false || $parsed->format($format) !== $string) {
            throw new InvalidArgumentException("Must be {$expected}.");
        }

        return $string;
    }

    private static function normalizeTimeZone(mixed $value): string
    {
        $timeZone = self::normalizeString($value);

        if (! in_array($timeZone, timezone_identifiers_list(), true)) {
            throw new InvalidArgumentException('Must be a valid IANA time zone identifier, such as Europe/Vienna.');
        }

        return $timeZone;
    }

    private static function normalizeLatLon(mixed $value): string
    {
        $string = is_array($value) ? implode(',', array_map(self::normalizeString(...), array_values($value))) : self::normalizeString($value);
        $string = preg_replace('/\s+/', '', $string) ?? '';

        if (preg_match('/^(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)$/', $string, $matches) !== 1
            || abs((float) $matches[1]) > 90
            || abs((float) $matches[2]) > 180) {
            throw new InvalidArgumentException('Must be latitude,longitude, for example 40.7128,-74.0060.');
        }

        return $string;
    }

    private static function plainText(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        return mb_trim(html_entity_decode(strip_tags($value)));
    }
}
