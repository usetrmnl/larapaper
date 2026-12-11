<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\ResolvesUserRecipes;
use App\Models\Plugin;
use App\Support\CustomFieldConditions;
use App\Support\CustomFieldValidator;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Update recipe settings: render options, data strategy, polling URL, and configuration values for the recipe\'s custom fields. Returns the webhook URL when strategy is webhook. Configuration is validated against the recipe\'s fields; if values are invalid or required ones are missing, nothing is saved and you must ask the user for them.')]
class UpdateRecipeSettingsTool extends Tool
{
    use ResolvesUserRecipes;

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'id' => 'required|integer',
            'markup_language' => 'nullable|string|in:blade,liquid',
            'preferred_renderer' => 'nullable|string|in:trmnl-liquid',
            'framework_version' => 'nullable|string',
            'data_strategy' => 'nullable|string|in:polling,webhook,static',
            'polling_url' => 'nullable|string',
            'polling_verb' => 'nullable|string|in:get,post',
            'data_stale_minutes' => 'nullable|integer|min:1',
            'configuration' => 'nullable|array',
            'configuration.*.keyname' => 'required|string',
            'configuration.*.value' => 'present|nullable',
        ]);

        $plugin = $this->findUserRecipeOrFail($request, $validated['id']);

        if ($plugin instanceof Response) {
            return $plugin;
        }

        if (array_key_exists('framework_version', $validated) && $validated['framework_version'] !== null) {
            try {
                Plugin::validateFrameworkVersion($validated['framework_version'], function (string $message): void {
                    throw ValidationException::withMessages([
                        'framework_version' => $message,
                    ]);
                });
            } catch (ValidationException $exception) {
                $message = $exception->errors()['framework_version'][0] ?? $exception->getMessage();

                return Response::error($message);
            }
        }

        $configuration = null;

        if (isset($validated['configuration'])) {
            $configuration = $this->resolveConfiguration(
                $plugin,
                collect($validated['configuration'])->pluck('value', 'keyname')->all(),
            );

            if ($configuration instanceof Response) {
                return $configuration;
            }

            $plugin->configuration = $configuration;
        }

        $effectiveStrategy = $validated['data_strategy'] ?? $plugin->data_strategy;
        $effectivePollingUrl = array_key_exists('polling_url', $validated)
            ? $validated['polling_url']
            : $plugin->polling_url;

        if ($error = $this->validatePollingConfiguration($plugin, $effectiveStrategy, $effectivePollingUrl)) {
            return $error;
        }

        $updates = Arr::only($validated, [
            'markup_language',
            'preferred_renderer',
            'framework_version',
            'data_strategy',
            'polling_url',
            'polling_verb',
            'data_stale_minutes',
        ]);

        if ($configuration !== null) {
            $updates['configuration'] = $configuration;
        }

        if ($updates === []) {
            return Response::error('No settings were provided to update.');
        }

        $plugin->update($updates);
        $plugin->refresh();

        return Response::json($this->recipeSettingsPayload($plugin));
    }

    /**
     * Merge the given values into the recipe's configuration, or return an error that lists every invalid or missing field.
     *
     * @param  array<array-key, mixed>  $input
     * @return array<string, mixed>|Response
     */
    protected function resolveConfiguration(Plugin $plugin, array $input): array|Response
    {
        $fields = $this->recipeConfigurationFields($plugin);

        if ($fields === []) {
            return Response::error('This recipe has no configuration fields.');
        }

        ['values' => $values, 'errors' => $errors] = CustomFieldValidator::normalize($fields, $input);

        $current = is_array($plugin->configuration) ? $plugin->configuration : [];
        $merged = CustomFieldValidator::merge($current, $values);

        $problems = [];

        foreach ($errors as $key => $error) {
            $problems[] = "- {$key}: {$error}";
        }

        foreach (CustomFieldValidator::missingRequired($fields, $merged) as $field) {
            $key = CustomFieldConditions::fieldKey($field);

            if (isset($errors[$key])) {
                continue;
            }

            $problems[] = "- {$key}: Required. ".json_encode(
                CustomFieldValidator::describeField($field, $fields, $merged),
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            );
        }

        if ($problems !== []) {
            return Response::error(implode("\n", [
                'The configuration is invalid. Nothing was saved.',
                ...$problems,
                'Ask the user for these values; do not invent them.',
            ]));
        }

        return $merged;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('The recipe ID.')->required(),
            'markup_language' => $schema->string()->description('Markup language: blade or liquid.'),
            'preferred_renderer' => $schema->string()->description('Preferred renderer. Use trmnl-liquid for the external renderer, or omit for the default.'),
            'framework_version' => $schema->string()->description('TRMNL framework version in X.Y.Z format. Leave blank for the latest version (default).'),
            'data_strategy' => $schema->string()->description('Data strategy: polling, webhook, or static.'),
            'polling_url' => $schema->string()->description('URL to poll when data strategy is polling.'),
            'polling_verb' => $schema->string()->description('HTTP verb for polling: get or post.'),
            'data_stale_minutes' => $schema->integer()->description('Minutes before polled data is considered stale.'),
            'configuration' => $schema->array()
                ->items($schema->object([
                    'keyname' => $schema->string()->description('The field keyname from configuration_fields.')->required(),
                    'value' => $schema->string()->description('The value as a string: numbers as digits, booleans as true or false, several select options or multi_string items comma-separated, code as JSON. An empty string clears the value.')->required(),
                ]))
                ->description('Configuration values to set, one entry per field; merged into the current configuration. Call get-recipe first to see configuration_fields (keyname, type, options, required) and missing_required_configuration. Never guess secrets such as API keys: ask the user.'),
        ];
    }
}
