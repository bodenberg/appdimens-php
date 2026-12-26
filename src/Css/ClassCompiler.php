<?php

declare(strict_types=1);

namespace AppDimens\Css;

use AppDimens\AppDimensException;
use AppDimens\UiModeType;

/**
 * Compiles the dimension classes and the `data-dimen` attribute of the Web library into CSS rules, so pages need no
 * JavaScript: `class="p:16sdp fs@sw600:18ssp"`, `data-dimen="padding: 8sdp 16sdp; font-size: 14ssp"`.
 *
 * Conditions after `@`: `landscape`, `portrait`, `sw600`, `w840`, `h480`, the device modes (`tv`, `watch`…) and `mw`. The
 * last two need `<html data-ad-mode="tv">` / `data-ad-multi-window`, which the Web library or your template sets.
 */
final class ClassCompiler
{
    /** @internal */
    public const PROPERTY = '/^(?:--[a-zA-Z0-9_-]+|-?[a-z][a-z0-9-]*)$/D';
    /** Text that could leave the declaration: braces, `;`, comments, `<`, or a backslash before the closing brace. @internal */
    public const UNSAFE = '~[{};<]|/\*|\\\\(?:$|[\s{};])~D';

    private const CLASS_NAME = '/^(-{0,2}[a-zA-Z][a-zA-Z0-9-]*)((?:@[a-zA-Z0-9.-]+)*):(.+?)(!?)$/D';
    private const ALIASES = [
        'p' => ['padding'], 'pt' => ['padding-top'], 'pr' => ['padding-right'], 'pb' => ['padding-bottom'], 'pl' => ['padding-left'],
        'px' => ['padding-inline'], 'py' => ['padding-block'], 'ps' => ['padding-inline-start'], 'pe' => ['padding-inline-end'],
        'm' => ['margin'], 'mt' => ['margin-top'], 'mr' => ['margin-right'], 'mb' => ['margin-bottom'], 'ml' => ['margin-left'],
        'mx' => ['margin-inline'], 'my' => ['margin-block'], 'ms' => ['margin-inline-start'], 'me' => ['margin-inline-end'],
        'w' => ['width'], 'h' => ['height'], 'size' => ['width', 'height'],
        'minw' => ['min-width'], 'minh' => ['min-height'], 'maxw' => ['max-width'], 'maxh' => ['max-height'],
        'fs' => ['font-size'], 'lh' => ['line-height'], 'ls' => ['letter-spacing'],
        'gap' => ['gap'], 'gapx' => ['column-gap'], 'gapy' => ['row-gap'],
        'r' => ['border-radius'], 'radius' => ['border-radius'], 'bw' => ['border-width'], 'ow' => ['outline-width'],
        'basis' => ['flex-basis'], 'indent' => ['text-indent'],
    ];

    /** @var array<string, array{string, float}> rule and cascade order, by source */
    private array $rules = [];

    /** Adds the classes of a `class` attribute. Classes of other tools are ignored. */
    public function addClasses(string $classes): void
    {
        foreach (preg_split('/\s+/', $classes, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $class) {
            if (!isset($this->rules['.' . $class])) {
                $rule = self::compileClass($class);
                if ($rule !== null) {
                    $this->rules['.' . $class] = $rule;
                }
            }
        }
    }

    /** Adds the value of a `data-dimen` attribute. Throws on a mistake, to show it during development. */
    public function addAttribute(string $value, ?string $selector = null): void
    {
        $selector ??= '[data-dimen="' . strtr($value, ['"' => '\\"', '\\' => '\\\\', "\n" => '\\a ', "\r" => '\\d ', "\f" => '\\c ']) . '"]';
        foreach (explode(';', $value) as $i => $declaration) {
            if (trim($declaration) === '') {
                continue;
            }
            $parts = explode(':', $declaration, 2);
            if (count($parts) !== 2) {
                throw new AppDimensException(sprintf('data-dimen: missing ":" in "%s"', trim($declaration)));
            }
            $conditions = explode('@', trim($parts[0]));
            $property = trim((string) array_shift($conditions));
            $text = trim($parts[1]);
            $important = preg_match('/!(important)?$/D', $text) === 1;
            $text = (string) preg_replace('/\s*!(important)?$/D', '', $text);
            $properties = self::properties($property);
            $where = self::conditions($conditions);
            if ($text === '' || preg_match(self::UNSAFE, $text) === 1 || $properties === null || $where === null) {
                throw new AppDimensException(sprintf('data-dimen: "%s" has an unknown property or condition, or an invalid value', trim($declaration)));
            }
            $this->rules[$selector . '#' . $i] = self::rule($selector, $where, $properties, Literals::value($text), $important);
        }
    }

    /** Finds the `class` and `data-dimen` attributes of a piece of HTML. Mistakes in them are ignored here. */
    public function addHtml(string $html): void
    {
        preg_match_all('/\s(class|data-dimen)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $html, $found, PREG_SET_ORDER);
        foreach ($found as $m) {
            $value = html_entity_decode(($m[2] ?? '') !== '' ? $m[2] : ($m[3] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (strtolower($m[1]) === 'class') {
                $this->addClasses($value);
                continue;
            }
            $previous = $this->rules;
            try {
                $this->addAttribute($value);
            } catch (AppDimensException) {
                $this->rules = $previous;
            }
        }
    }

    /** The rules, in cascade order: device and size > device > size (larger last) > orientation > the rest. */
    public function css(): string
    {
        $rules = array_values($this->rules);
        usort($rules, static fn (array $a, array $b): int => $a[1] <=> $b[1]);

        return implode("\n", array_column($rules, 0));
    }

    /** Rules added since the last call, for pages that are sent in pieces. */
    public function flush(): string
    {
        $css = $this->css();
        $this->rules = [];

        return $css;
    }

    /** @return array{string, float}|null */
    private static function compileClass(string $class): ?array
    {
        if (preg_match(self::CLASS_NAME, $class, $m) !== 1) {
            return null;
        }
        $properties = self::properties($m[1]);
        $value = str_replace('_', ' ', $m[3]);
        if ($properties === null || preg_match(self::UNSAFE, $value) === 1 || !Literals::has($value)) {
            return null;
        }
        $conditions = self::conditions($m[2] === '' ? [] : explode('@', substr($m[2], 1)));
        if ($conditions === null) {
            return null;
        }
        try {
            $value = Literals::value($value);
        } catch (AppDimensException) {
            return null; // for example 16sdpPx, which CSS cannot express
        }

        return self::rule('.' . self::escape($class), $conditions, $properties, $value, $m[4] === '!');
    }

    /** @return non-empty-list<string>|null */
    private static function properties(string $name): ?array
    {
        return self::ALIASES[$name] ?? (preg_match(self::PROPERTY, $name) === 1 ? [$name] : null);
    }

    /**
     * @param array<string> $parts
     *
     * @return array{media: list<string>, root: string, order: float}|null null when one is unknown
     */
    private static function conditions(array $parts): ?array
    {
        $orientation = $mode = null;
        $multiWindow = false;
        $sizes = [];
        $threshold = 0.0;
        foreach ($parts as $part) {
            $part = strtolower(trim($part));
            if ($part === '') {
                continue;
            }
            if ($part === 'landscape' || $part === 'portrait') {
                $orientation = $part;
            } elseif ($part === 'mw' || $part === 'multi-window') {
                $multiWindow = true;
            } elseif (preg_match('/^(sw|w|h)(\d+(?:\.\d+)?)(?:dp)?$/D', $part, $m) === 1) {
                $size = Number::text((float) $m[2]);
                if ($m[1] !== 'h') {
                    $sizes[] = "(min-width: {$size}px)";
                }
                if ($m[1] !== 'w') {
                    $sizes[] = "(min-height: {$size}px)";
                }
                $threshold += (float) $m[2];
            } elseif (UiModeType::tryFrom($part === 'television' ? 'tv' : $part) !== null) {
                $mode = $part === 'television' ? 'tv' : $part;
            } else {
                return null;
            }
        }
        $device = $mode !== null || $multiWindow;
        $rank = $device && $sizes !== [] ? 5 : ($device ? 4 : ($sizes !== [] ? 3 : ($orientation !== null ? 2 : 1)));
        $root = ($mode === null ? '' : "[data-ad-mode=\"$mode\"]") . ($multiWindow ? '[data-ad-multi-window]' : '');

        return [
            'media' => $orientation === null ? $sizes : ["(orientation: $orientation)", ...$sizes],
            'root' => $root === '' ? '' : ":root$root ",
            'order' => $rank * 1e7 + min($threshold, 9e6) + ($orientation === null ? 0.0 : 0.5),
        ];
    }

    /**
     * @param array{media: list<string>, root: string, order: float} $where
     * @param list<string> $properties
     *
     * @return array{string, float}
     */
    private static function rule(string $selector, array $where, array $properties, string $value, bool $important): array
    {
        $body = implode(';', array_map(static fn (string $p): string => $p . ':' . $value . ($important ? ' !important' : ''), $properties));
        $css = $where['root'] . $selector . '{' . $body . '}';

        return [$where['media'] === [] ? $css : '@media ' . implode(' and ', $where['media']) . '{' . $css . '}', $where['order']];
    }

    /** `CSS.escape()` of the browsers, for a class name (which starts with a letter or hyphen here). */
    private static function escape(string $name): string
    {
        return (string) preg_replace_callback(
            '/[\x00-\x2C\x2E\x2F\x3A-\x40\x5B-\x5E\x60\x7B-\x7F]/',
            static fn (array $m): string => ord($m[0]) < 0x20 || $m[0] === "\x7F" ? '\\' . dechex(ord($m[0])) . ' ' : '\\' . $m[0],
            $name,
        );
    }
}
