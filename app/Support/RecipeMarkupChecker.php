<?php

namespace App\Support;

use App\Liquid\PluginLiquidEnvironment;
use App\Models\Plugin;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Compilers\BladeCompiler;
use Keepsuit\Liquid\Exceptions\LiquidException;
use ParseError;
use PhpToken;
use Throwable;

class RecipeMarkupChecker
{
    /**
     * Check syntax for a recipe's markup at the given layout size without executing or rendering it.
     *
     * @return array{ok: true, size: string}|array{ok: false, size: string, message: string, layout?: string, line?: int, excerpt?: string}
     */
    public static function check(Plugin $plugin, string $size = 'full'): array
    {
        $parts = $plugin->getMarkupPartsForSize($size);

        if ($parts === []) {
            return self::success($size);
        }

        $markup = implode("\n", $parts);

        if ($plugin->markup_language === 'liquid') {
            return self::checkLiquid($plugin, $size, $parts, $markup);
        }

        if (! UserBladeExecution::allowed()) {
            return self::failure($size, UserBladeExecution::DISABLED_MESSAGE);
        }

        return self::checkBlade($size, $parts, $markup);
    }

    /**
     * @param  array<string, string>  $parts
     * @return array{ok: true, size: string}|array{ok: false, size: string, message: string, layout?: string, line?: int, excerpt?: string}
     */
    private static function checkLiquid(Plugin $plugin, string $size, array $parts, string $markup): array
    {
        try {
            PluginLiquidEnvironment::make()->parseString($plugin->prepareLiquidMarkup($markup));
        } catch (LiquidException $exception) {
            return self::failure($size, $exception->toLiquidErrorMessage(), $parts, $exception->lineNumber);
        } catch (Throwable $exception) {
            return self::failure($size, $exception->getMessage());
        }

        return self::success($size);
    }

    /**
     * @param  array<string, string>  $parts
     * @return array{ok: true, size: string}|array{ok: false, size: string, message: string, layout?: string, line?: int, excerpt?: string}
     */
    private static function checkBlade(string $size, array $parts, string $markup): array
    {
        try {
            PhpToken::tokenize(Blade::compileString($markup), TOKEN_PARSE);
        } catch (ParseError $exception) {
            return self::failure($size, $exception->getMessage(), $parts, self::bladeSourceLine($markup));
        } catch (Throwable $exception) {
            return self::failure($size, $exception->getMessage());
        }

        return self::success($size);
    }

    /**
     * Component tags compile to multi-line PHP, which shifts line numbers. Compiling again without them
     * keeps compiled lines aligned with the source, so the parse error line maps back to the markup.
     */
    private static function bladeSourceLine(string $markup): ?int
    {
        /** @var BladeCompiler $compiler */
        $compiler = clone app('blade.compiler');
        $compiler->withoutComponentTags();

        try {
            PhpToken::tokenize($compiler->compileString($markup), TOKEN_PARSE);
        } catch (ParseError $exception) {
            return $exception->getLine();
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    /**
     * @return array{ok: true, size: string}
     */
    private static function success(string $size): array
    {
        return [
            'ok' => true,
            'size' => $size,
        ];
    }

    /**
     * @param  array<string, string>  $parts
     * @return array{ok: false, size: string, message: string, layout?: string, line?: int, excerpt?: string}
     */
    private static function failure(string $size, string $message, array $parts = [], ?int $combinedLine = null): array
    {
        $payload = [
            'ok' => false,
            'size' => $size,
            'message' => $message,
        ];

        if ($combinedLine === null || $combinedLine < 1) {
            return $payload;
        }

        $remainingLine = $combinedLine;

        foreach ($parts as $layout => $source) {
            $lines = preg_split('/\r\n|\r|\n/', $source) ?: [$source];

            if ($remainingLine <= count($lines)) {
                $payload['layout'] = $layout;
                $payload['line'] = $remainingLine;
                $payload['excerpt'] = self::formatExcerpt($lines, $remainingLine);

                return $payload;
            }

            $remainingLine -= count($lines);
        }

        return $payload;
    }

    /**
     * @param  list<string>  $lines
     */
    private static function formatExcerpt(array $lines, int $errorLine, int $context = 2): string
    {
        $start = max(1, $errorLine - $context);
        $end = min(count($lines), $errorLine + $context);
        $width = mb_strlen((string) $end);
        $formatted = [];

        for ($lineNumber = $start; $lineNumber <= $end; ++$lineNumber) {
            $marker = $lineNumber === $errorLine ? '>' : ' ';
            $formatted[] = sprintf('%s %'.$width.'d | %s', $marker, $lineNumber, $lines[$lineNumber - 1]);
        }

        return implode("\n", $formatted);
    }
}
