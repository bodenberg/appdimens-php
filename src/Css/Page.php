<?php

declare(strict_types=1);

namespace AppDimens\Css;

use AppDimens\AppDimensException;
use AppDimens\Custom\StrategyRegistry;
use AppDimens\Strategy;
use AppDimens\Token;
use AppDimens\Version;

/**
 * Puts AppDimens in HTML pages: the style block with the variables, and the rules for the dimension classes that a page
 * uses. The Laravel, Symfony and WordPress integrations are thin layers over this class.
 *
 * ```php
 * $page = new Page();
 * echo $page->inject($html); // adds everything the page needs before </head>
 * ```
 */
final class Page
{
    private ?string $variables = null;
    /** @var array<string, true> strategies whose variables are always there */
    private readonly array $included;

    /**
     * @param list<Strategy> $strategies always included, so that your own CSS files can use them
     * @param (\Closure(string, \Closure(): string): string)|null $cache `fn (string $key, Closure $make)`: returns the kept
     *        text for the key, or makes and keeps it. The curves of power, auto and logarithmic take a few milliseconds.
     */
    public function __construct(
        private readonly array $strategies = [Strategy::SCALED],
        public readonly StrategyRegistry $custom = new StrategyRegistry(),
        private readonly ?\Closure $cache = null,
    ) {
        $this->included = array_fill_keys(array_column($strategies, 'value'), true);
    }

    /**
     * From configuration files.
     *
     * @param array{strategies?: array<string>|null, custom?: string|array<mixed>|null} $config `custom` is JSON text, the
     *        path of a `.json` file, or the document as an array
     * @param (\Closure(string, \Closure(): string): string)|null $cache
     */
    public static function fromConfig(array $config, ?\Closure $cache = null): self
    {
        $strategies = array_map(
            static fn (string $name): Strategy => Strategy::tryFrom($name) ?? throw new AppDimensException(sprintf(
                'unknown strategy "%s" (expected %s)',
                $name,
                implode(', ', array_column(Strategy::cases(), 'value')),
            )),
            $config['strategies'] ?? ['scaled'],
        );
        $registry = new StrategyRegistry();
        $custom = $config['custom'] ?? null;
        if (is_string($custom) && str_ends_with($custom, '.json')) {
            $text = is_file($custom) ? file_get_contents($custom) : false;
            $custom = is_string($text) ? $text : throw new AppDimensException(sprintf('the file "%s" cannot be read', $custom));
        }
        if ($custom !== null && $custom !== '' && $custom !== []) {
            $registry->load($custom);
        }

        return new self(array_values($strategies), $registry, $cache);
    }

    /**
     * CSS of the variables. A custom strategy that CSS cannot express becomes a comment that says why, so that one of
     * them never takes the page down.
     */
    public function variables(): string
    {
        return $this->variables ??= $this->remember(['page', $this->strategyNames(), $this->customKey()], function (): string {
            $css = (new Stylesheet($this->strategies))->responsive();
            if ($this->custom->all() === [] && $this->custom->pick(null)->id === 'scaled') {
                return $css;
            }
            foreach (['' => $this->custom->pick(null)] + $this->custom->all() as $key => $strategy) {
                $suffix = $key === '' ? '' : '-' . $strategy->cssName();
                $css .= $this->customCss("var(--cdp$suffix) var(--csp$suffix)");
            }

            return $css;
        });
    }

    /** The `<style>` element with {@see variables()}. */
    public function styles(?string $nonce = null): string
    {
        return self::element($this->variables(), 'appdimens', $nonce);
    }

    /** CSS value or whole declaration text with the names replaced: {@see Literals::value()}. */
    public function css(string $value): string
    {
        return Literals::value($value);
    }

    /**
     * CSS for the dimension classes and `data-dimen` attributes found in some HTML, with the variables of strategies
     * that are not always included.
     */
    public function rules(string $html): string
    {
        // Most pages of a site have none, and this is much cheaper than reading every attribute.
        if (!str_contains($html, 'data-dimen') && preg_match('/\d(?:p|pw|f|a|dg|fl|ft|i|log|pr|d|)[shw](?:dp|sp|em)|\dc[ds]p/', $html) !== 1) {
            return '';
        }
        $compiler = new ClassCompiler();
        $compiler->addHtml($html);
        $css = $compiler->css();
        if ($css === '') {
            return '';
        }
        preg_match_all('/var\(--([A-Za-z0-9_-]+)\)/', $css, $m);
        $missing = [];
        $custom = [];
        foreach (array_unique($m[1]) as $name) {
            $token = Token::tryParse($name);
            if ($token !== null && !isset($this->included[$token->strategy->value])) {
                $missing[] = "var(--$name)";
            } elseif ($token === null && preg_match('/^c[ds]p(-.+)?$/D', $name, $n) === 1 && !$this->hasCustom($n[1] ?? '')) {
                $custom[] = "var(--$name)";
            }
        }
        sort($missing);
        $variables = $missing === [] ? '' : $this->remember(['names', $missing], static fn (): string => Stylesheet::forCss(implode(' ', $missing))->responsive());
        foreach ($custom as $name) {
            $variables .= $this->customCss($name);
        }

        return $variables . $css;
    }

    /**
     * Adds to a complete HTML page the variables and the rules for its dimension classes, just before `</head>`. HTML
     * without a head, such as a fragment, comes back as it was.
     */
    public function inject(string $html, ?string $nonce = null, bool $variables = true): string
    {
        $head = stripos($html, '</head>');
        if ($head === false) {
            return $html;
        }
        $rules = $this->rules($html);
        $added = ($variables ? $this->styles($nonce) : '') . ($rules === '' ? '' : self::element($rules, 'appdimens-rules', $nonce));

        return substr_replace($html, $added, $head, 0);
    }

    private function hasCustom(string $suffix): bool
    {
        if ($suffix === '') {
            return $this->custom->all() !== [] || $this->custom->pick(null)->id !== 'scaled';
        }
        foreach ($this->custom->all() as $strategy) {
            if ('-' . $strategy->cssName() === $suffix) {
                return true;
            }
        }

        return false;
    }

    private function customCss(string $names): string
    {
        try {
            return Stylesheet::forCss($names, $this->custom)->responsive();
        } catch (AppDimensException $e) {
            return '/* appdimens: ' . preg_replace('~[<>{}\\\\]|\*/~', ' ', $e->getMessage()) . " */\n";
        }
    }

    private static function element(string $css, string $id, ?string $nonce): string
    {
        return '<style id="' . $id . '"' . ($nonce === null ? '' : ' nonce="' . htmlspecialchars($nonce, ENT_QUOTES) . '"') . ">\n" . rtrim($css) . "\n</style>\n";
    }

    /** @return list<string> */
    private function strategyNames(): array
    {
        return array_column($this->strategies, 'value');
    }

    private function customKey(): ?string
    {
        try {
            return $this->custom->toJson();
        } catch (AppDimensException) {
            return null; // made of PHP code: never cached
        }
    }

    /** @param list<mixed> $parts */
    private function remember(array $parts, \Closure $make): string
    {
        if ($this->cache === null || in_array(null, $parts, true)) {
            return $make();
        }

        return ($this->cache)('appdimens.' . hash('sha256', (string) json_encode([Version::NUMBER, $parts])), $make);
    }
}
