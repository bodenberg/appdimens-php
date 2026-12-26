<?php

declare(strict_types=1);

namespace AppDimens\Css;

use AppDimens\AppDimensException;
use AppDimens\Token;

/**
 * Turns AppDimens names inside CSS into responsive `calc()`: `8sdp 16sdp` → `calc(8 * var(--sdp)) calc(16 * var(--sdp))`.
 *
 * It gives the same text as `dimenCss()` of the Web library. The variables come from {@see Stylesheet}, or from the Web
 * library when the page uses it.
 */
final class Literals
{
    private const NUMBER = '-?(?:\d+(?:\.\d*)?|\.\d+)';
    private const BUILT_IN = '/^(' . self::NUMBER . ')([a-zA-Z]+)$/D';
    private const CUSTOM = '/^(' . self::NUMBER . ')(cdp|csp)(?:-([A-Za-z0-9_-]+))?$/D';
    private const LITERAL = '(' . self::NUMBER . '[a-zA-Z]+(?:-[A-Za-z0-9_-]+)?)';
    /** Inside one value. */
    private const IN_VALUE = '~(^|[\s,(/*])' . self::LITERAL . '(?=$|[\s,)/*])~D';
    /** Inside a whole stylesheet, where a literal can also follow `:` and come before `;`, `!` or `}`. */
    private const IN_STYLESHEET = '~(^|[\s,(/*:])' . self::LITERAL . '(?=$|[\s,)/*;!}])~D';
    /** `url(…)`, quoted text and comments stay as they are. */
    private const OPAQUE = '~(url\([^)]*\)|"(?:[^"\\\\]|\\\\.)*+"|\'(?:[^\'\\\\]|\\\\.)*+\'|/\*.*?\*/)~is';

    /** One value of a declaration. Throws on names that CSS cannot express, such as `16sdpPx`. */
    public static function value(string $value): string
    {
        return self::replace($value, self::one(...));
    }

    /** A whole stylesheet: `.card{padding:8sdp 16sdp}`. */
    public static function stylesheet(string $css): string
    {
        return self::map($css, self::IN_STYLESHEET, self::one(...));
    }

    /**
     * Declarations for a `style` attribute: `['padding' => '8sdp 16sdp', 'fontSize' => '14ssp']`. Escape the result with
     * `htmlspecialchars()` as you would any attribute.
     *
     * @param array<string, string|int|float|null> $style camelCase or CSS names; null leaves the property out
     */
    public static function style(array $style): string
    {
        $out = [];
        foreach ($style as $property => $value) {
            if ($value === null) {
                continue;
            }
            if (!str_starts_with($property, '--')) {
                $property = strtolower((string) preg_replace('/[A-Z]/', '-$0', $property));
            }
            if (preg_match(ClassCompiler::PROPERTY, $property) !== 1) {
                throw new AppDimensException(sprintf('"%s" is not a CSS property', $property));
            }
            $value = is_string($value) ? self::value($value) : Number::text((float) $value);
            if (preg_match(ClassCompiler::UNSAFE, $value) === 1) {
                throw new AppDimensException(sprintf('the value of "%s" has characters that could end the declaration', $property));
            }
            $out[] = $property . ':' . $value;
        }

        return implode(';', $out);
    }

    /** True when the value has at least one name. */
    public static function has(string $value): bool
    {
        $found = false;
        self::replace($value, static function (string $literal) use (&$found): string {
            $found = true;

            return $literal;
        });

        return $found;
    }

    /**
     * Calls `$map` with each literal of a value and puts the answer in its place.
     *
     * @param callable(string): string $map
     */
    public static function replace(string $value, callable $map): string
    {
        return self::map($value, self::IN_VALUE, $map);
    }

    /**
     * `16cdp-brand` taken apart, or null when it is not a custom-strategy literal.
     *
     * @return array{value: float, text: bool, id: ?string}|null
     */
    public static function custom(string $literal): ?array
    {
        if (preg_match(self::CUSTOM, trim($literal), $m) !== 1) {
            return null;
        }

        return ['value' => (float) $m[1], 'text' => $m[2] === 'csp', 'id' => $m[3] ?? null];
    }

    /**
     * Names (without the number) used in a stylesheet or value: `['sdp', 'cdp-brand']`.
     *
     * @return list<string>
     */
    public static function names(string $css): array
    {
        $names = [];
        self::map($css, self::IN_STYLESHEET, static function (string $literal) use (&$names): string {
            $names[ltrim($literal, '-.0123456789')] = true;

            return $literal;
        });

        return array_map('strval', array_keys($names));
    }

    private static function one(string $literal): string
    {
        $custom = self::custom($literal);
        if ($custom !== null) {
            $name = ($custom['text'] ? 'csp' : 'cdp') . ($custom['id'] === null ? '' : '-' . $custom['id']);

            return sprintf('calc(%s * var(--%s))', Number::text($custom['value']), $name);
        }
        $name = Token::parse(preg_match(self::BUILT_IN, $literal, $m) === 1 ? $m[2] : $literal)->cssName()
            ?? throw new AppDimensException(sprintf('"%s" has no CSS form: names in physical pixels, and text with an inverter, only exist as numbers', $literal));

        return sprintf('calc(%s * var(--%s))', Number::text((float) $literal), $name);
    }

    /** @param callable(string): string $map */
    private static function map(string $css, string $pattern, callable $map): string
    {
        $parts = preg_split(self::OPAQUE, $css, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            throw new AppDimensException('the CSS could not be read: ' . preg_last_error_msg());
        }
        foreach ($parts as $i => $part) {
            if ($i % 2 === 0) {
                $parts[$i] = preg_replace_callback($pattern, static function (array $m) use ($map): string {
                    $known = self::custom($m[2]) !== null
                        || (preg_match(self::BUILT_IN, $m[2], $n) === 1 && Token::tryParse($n[2]) !== null);

                    return $known ? $m[1] . $map($m[2]) : $m[0];
                }, $part) ?? throw new AppDimensException('the CSS could not be read: ' . preg_last_error_msg());
            }
        }

        return implode('', $parts);
    }

    private function __construct()
    {
    }
}
