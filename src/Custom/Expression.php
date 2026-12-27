<?php

declare(strict_types=1);

namespace AppDimens\Custom;

use AppDimens\AppDimensException;
use AppDimens\DeviceClass;
use AppDimens\DimenMetrics;

/**
 * The formula language shared by every AppDimens library: `base * pow(sw / 360, 0.8)`, `tablet ? 1.2 : 1`.
 *
 * The text is parsed into closures of this class. It is never turned into PHP code, and it has no loops, assignments
 * or access to PHP, so a formula from a database or from the network is safe to load.
 */
final class Expression
{
    public const SCREEN_NAMES = [
        'sw', 'width', 'height', 'shortSide', 'longSide', 'diagonal', 'perimeter', 'aspectRatio', 'density', 'fontScale',
        'landscape', 'portrait', 'multiWindow', 'phone', 'tablet', 'desktop', 'tv', 'watch', 'car', 'vr', 'pi', 'e',
    ];
    public const CURVE_NAMES = [...self::SCREEN_NAMES, 'ratio', 'axis', 'ref', 'refWidth', 'refHeight'];
    public const FORMULA_NAMES = [...self::CURVE_NAMES, 'base', 'scaled', 'factor'];

    /** Limits that keep hostile text from using up memory. Real formulas are far below them. */
    private const MAX_LENGTH = 10000;
    private const MAX_DEPTH = 64;
    private const MAX_OPERATORS = 300;

    /** @var array<string, array{int, int}> least and most arguments */
    private const FUNCTIONS = [
        'min' => [1, PHP_INT_MAX], 'max' => [1, PHP_INT_MAX], 'clamp' => [3, 3], 'pow' => [2, 2], 'sqrt' => [1, 1],
        'exp' => [1, 1], 'abs' => [1, 1], 'ln' => [1, 1], 'log' => [1, 1], 'log10' => [1, 1], 'log2' => [1, 1],
        'sign' => [1, 1], 'floor' => [1, 1], 'ceil' => [1, 1], 'round' => [1, 1], 'lerp' => [3, 3], 'step' => [2, 2],
        'smoothstep' => [3, 3],
    ];
    private const LEVELS = [['||'], ['&&'], ['==', '!=', '<=', '>=', '<', '>'], ['+', '-'], ['*', '/', '%']];
    private const COMPARISONS = 2;
    private const TOKEN = '/\G[ \t\r\n\f\v]*(?:(?<number>(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?)|(?<name>[A-Za-z_][A-Za-z0-9_]*)|(?<symbol>&&|\|\||[=!<>]=|[-+*\/%^<>!?:(),]))/';

    /** @var list<array{string, string, int}> kind, text, offset */
    private array $tokens = [];
    private int $position = 0;
    private int $depth = 0;
    private int $operators = 0;
    /** @var array<string, true> variables that were read */
    private array $reads = [];
    /** @var \Closure(array<string, float>): float */
    private \Closure $run;
    /** What multiplies `base`, when the formula is only that. */
    private ?\Closure $coefficient = null;

    /** @param list<string> $allowed */
    private function __construct(public readonly string $source, private array $allowed)
    {
        if (strlen($source) > self::MAX_LENGTH) {
            throw new AppDimensException(sprintf('the formula is longer than %d characters', self::MAX_LENGTH));
        }
        $this->tokenize();
        $root = $this->expression();
        if ($this->tokens[$this->position][0] !== 'end') {
            throw $this->error('unexpected "' . $this->tokens[$this->position][1] . '"');
        }
        $this->run = $root->run;
        $this->coefficient = $root->coefficient;
        $this->tokens = [];
        $this->allowed = [];
    }

    /** @param list<string> $names variables that may be used */
    public static function parse(string $source, array $names = self::FORMULA_NAMES): self
    {
        return new self($source, $names);
    }

    /** @param array<string, float> $variables see {@see variables()} */
    public function evaluate(array $variables): float
    {
        return ($this->run)($variables);
    }

    /** True when the formula is `base × something that does not depend on the value`. */
    public function isProportional(): bool
    {
        return $this->coefficient !== null;
    }

    /** @param array<string, float> $variables */
    public function evaluateCoefficient(array $variables): float
    {
        return $this->coefficient === null ? NAN : ($this->coefficient)($variables);
    }

    /** True when the formula reads one of these variables. */
    public function reads(string ...$names): bool
    {
        return array_intersect_key($this->reads, array_flip($names)) !== [];
    }

    /** @return list<string> variables read by the formula */
    public function names(): array
    {
        return array_keys($this->reads);
    }

    /** @return array<string, float> */
    public static function variables(DimenMetrics $m, float $ratio, float $axis, float $reference, ReferenceScreen $screen): array
    {
        $variables = [
            'sw' => $m->smallestWidth, 'width' => $m->width, 'height' => $m->height, 'shortSide' => $m->shortSide,
            'longSide' => $m->longSide, 'diagonal' => Axis::DIAGONAL->read($m->width, $m->height, 0.0),
            'perimeter' => $m->width + $m->height, 'aspectRatio' => $m->aspectRatio, 'density' => $m->density,
            'fontScale' => $m->fontScale, 'landscape' => $m->landscape ? 1.0 : 0.0, 'portrait' => $m->landscape ? 0.0 : 1.0,
            'multiWindow' => $m->multiWindow ? 1.0 : 0.0, 'pi' => M_PI, 'e' => M_E, 'ratio' => $ratio, 'axis' => $axis,
            'ref' => $reference, 'refWidth' => $screen->width, 'refHeight' => $screen->height,
            'base' => NAN, 'scaled' => NAN, 'factor' => NAN,
        ];
        foreach (DeviceClass::cases() as $device) {
            $variables[$device->value] = $m->device === $device ? 1.0 : 0.0;
        }

        return $variables;
    }

    private function tokenize(): void
    {
        $text = rtrim($this->source, " \t\r\n\f\v");
        $offset = 0;
        $length = strlen($text);
        while ($offset < $length) {
            if (preg_match(self::TOKEN, $text, $m, PREG_UNMATCHED_AS_NULL, $offset) !== 1) {
                throw $this->error('unexpected character', $offset);
            }
            foreach (['number', 'name', 'symbol'] as $kind) {
                if (isset($m[$kind])) {
                    $this->tokens[] = [$kind, $m[$kind], $offset + strlen((string) $m[0]) - strlen($m[$kind])];
                }
            }
            $offset += strlen((string) $m[0]);
        }
        $this->tokens[] = ['end', 'end of the formula', $length];
    }

    private function error(string $message, ?int $offset = null): AppDimensException
    {
        return new AppDimensException(sprintf('invalid formula at %d: %s in "%s"', $offset ?? $this->tokens[$this->position][2], $message, $this->source));
    }

    /** @param list<string> $symbols */
    private function take(array $symbols): ?string
    {
        [$kind, $text] = $this->tokens[$this->position];
        if ($kind === 'symbol' && in_array($text, $symbols, true)) {
            $this->position++;

            return $text;
        }

        return null;
    }

    private function need(string $symbol): void
    {
        if ($this->take([$symbol]) === null) {
            throw $this->error(sprintf('expected "%s"', $symbol));
        }
    }

    private function enter(): void
    {
        if (++$this->depth > self::MAX_DEPTH) {
            throw $this->error('nested too deeply');
        }
    }

    /**
     * Reads the operators of `$lowest` and tighter, and `? :` when it is 0. One call for all of them, not one for each
     * precedence level: a nested formula then stays below the 256 nested calls after which Xdebug stops the program.
     */
    private function expression(int $lowest = 0): Node
    {
        $nests = $lowest === 0;
        if ($nests) {
            $this->enter();
        }
        $left = $this->unary();
        $highest = count(self::LEVELS) - 1;
        while (($level = $this->operatorLevel()) !== null && $level >= $lowest && $level <= $highest) {
            $operator = $this->tokens[$this->position++][1];
            if (++$this->operators > self::MAX_OPERATORS) {
                throw $this->error('too many operators');
            }
            $right = $this->expression($level + 1);
            $left = new Node(
                self::operation($operator, $left->run, $right->run),
                $left->readsValue || $right->readsValue,
                self::coefficient($operator, $left, $right),
            );
            $highest = $level === self::COMPARISONS ? $level - 1 : $level; // a < b < c is an error
        }
        if ($nests && $this->take(['?']) !== null) {
            $yes = $this->expression();
            $this->need(':');
            $no = $this->expression();
            [$if, $then, $else] = [$left->run, $yes->run, $no->run];
            $left = new Node(static fn (array $v): float => $if($v) != 0.0 ? $then($v) : $else($v), $left->readsValue || $yes->readsValue || $no->readsValue);
        }
        if ($nests) {
            $this->depth--;
        }

        return $left;
    }

    private function operatorLevel(): ?int
    {
        [$kind, $text] = $this->tokens[$this->position];
        if ($kind === 'symbol') {
            foreach (self::LEVELS as $level => $operators) {
                if (in_array($text, $operators, true)) {
                    return $level;
                }
            }
        }

        return null;
    }

    private function unary(): Node
    {
        $operator = $this->take(['-', '+', '!']);
        if ($operator === null) {
            // A call to a function starts here and not in primary(), to nest one call less.
            [$kind, $text] = $this->tokens[$this->position];
            $base = $kind === 'name' && $this->tokens[$this->position + 1][1] === '(' ? $this->call($text) : $this->primary();
            if ($this->take(['^']) === null) {
                return $base;
            }
            // Tighter than the unary minus on its left, right associative.
            $this->enter();
            $exponent = $this->unary();
            $this->depth--;

            [$x, $y] = [$base->run, $exponent->run];

            return new Node(static fn (array $v): float => self::power($x($v), $y($v)), $base->readsValue || $exponent->readsValue);
        }
        $this->enter();
        $operand = $this->unary();
        $this->depth--;
        $value = $operand->run;

        return match ($operator) {
            '-' => new Node(static fn (array $v): float => -$value($v), $operand->readsValue),
            '!' => new Node(static fn (array $v): float => $value($v) == 0.0 ? 1.0 : 0.0, $operand->readsValue),
            default => $operand,
        };
    }

    private function primary(): Node
    {
        if ($this->take(['(']) !== null) {
            $inner = $this->expression();
            $this->need(')');

            return $inner;
        }
        [$kind, $text] = $this->tokens[$this->position];
        if ($kind === 'number') {
            $this->position++;
            $number = (float) $text;

            return new Node(static fn (array $v): float => $number);
        }
        if ($kind !== 'name') {
            throw $this->error('unexpected "' . $text . '"');
        }
        if ($text === 'true' || $text === 'false') {
            $this->position++;
            $number = $text === 'true' ? 1.0 : 0.0;

            return new Node(static fn (array $v): float => $number);
        }
        if (!in_array($text, $this->allowed, true)) {
            throw $this->error(sprintf('unknown name "%s" (allowed: %s)', $text, implode(', ', $this->allowed)));
        }
        $this->position++;
        $this->reads[$text] = true;

        return new Node(
            static fn (array $v): float => $v[$text],
            in_array($text, ['base', 'scaled', 'factor'], true),
            $text === 'base' ? static fn (array $v): float => 1.0 : null,
        );
    }

    private function call(string $name): Node
    {
        $limits = self::FUNCTIONS[$name] ?? throw $this->error(sprintf('unknown function "%s"', $name));
        $start = $this->tokens[$this->position][2];
        $this->position += 2;
        $arguments = [];
        $readsValue = false;
        if ($this->take([')']) === null) {
            do {
                $argument = $this->expression();
                $arguments[] = $argument->run;
                $readsValue = $readsValue || $argument->readsValue;
            } while ($this->take([',']) !== null);
            $this->need(')');
        }
        if (count($arguments) < $limits[0] || count($arguments) > $limits[1]) {
            throw $this->error(sprintf('%s() does not take %d arguments', $name, count($arguments)), $start);
        }
        $a = $arguments[0];
        $b = $arguments[1] ?? $a;
        $c = $arguments[2] ?? $a;

        $run = match ($name) {
            'min', 'max' => static function (array $v) use ($arguments, $name): float {
                $best = $arguments[0]($v);
                foreach ($arguments as $argument) {
                    $value = $argument($v);
                    if (is_nan($value)) {
                        return NAN;
                    }
                    if ($name === 'min' ? $value < $best : $value > $best) {
                        $best = $value;
                    }
                }

                return $best;
            },
            'clamp' => static function (array $v) use ($a, $b, $c): float {
                [$value, $low, $high] = [$a($v), $b($v), $c($v)];
                $value = $value > $high ? $high : $value;

                return $value < $low ? $low : $value;
            },
            'pow' => static fn (array $v): float => self::power($a($v), $b($v)),
            'sqrt' => static fn (array $v): float => sqrt($a($v)),
            'exp' => static fn (array $v): float => exp($a($v)),
            'abs' => static fn (array $v): float => abs($a($v)),
            'ln', 'log' => static fn (array $v): float => log($a($v)),
            'log10' => static fn (array $v): float => log10($a($v)),
            'log2' => static fn (array $v): float => log($a($v), 2),
            'sign' => static function (array $v) use ($a): float {
                $value = $a($v);

                return is_nan($value) ? NAN : (float) ($value <=> 0.0);
            },
            'floor' => static fn (array $v): float => floor($a($v)),
            'ceil' => static fn (array $v): float => ceil($a($v)),
            'round' => static fn (array $v): float => floor($a($v) + 0.5),
            'lerp' => static function (array $v) use ($a, $b, $c): float {
                $from = $a($v);

                return $from + ($b($v) - $from) * $c($v);
            },
            'step' => static fn (array $v): float => $b($v) < $a($v) ? 0.0 : 1.0,
            default => static function (array $v) use ($a, $b, $c): float { // smoothstep
                $low = $a($v);
                $t = fdiv($c($v) - $low, $b($v) - $low);
                $t = $t < 0.0 ? 0.0 : ($t > 1.0 ? 1.0 : $t);

                return $t * $t * (3.0 - 2.0 * $t);
            },
        };

        return new Node($run, $readsValue);
    }

    private static function operation(string $operator, \Closure $a, \Closure $b): \Closure
    {
        return match ($operator) {
            '||' => static fn (array $v): float => $a($v) != 0.0 || $b($v) != 0.0 ? 1.0 : 0.0,
            '&&' => static fn (array $v): float => $a($v) != 0.0 && $b($v) != 0.0 ? 1.0 : 0.0,
            '==' => static fn (array $v): float => $a($v) == $b($v) ? 1.0 : 0.0,
            '!=' => static fn (array $v): float => $a($v) != $b($v) ? 1.0 : 0.0,
            '<' => static fn (array $v): float => $a($v) < $b($v) ? 1.0 : 0.0,
            '<=' => static fn (array $v): float => $a($v) <= $b($v) ? 1.0 : 0.0,
            '>' => static fn (array $v): float => $a($v) > $b($v) ? 1.0 : 0.0,
            '>=' => static fn (array $v): float => $a($v) >= $b($v) ? 1.0 : 0.0,
            '+' => static fn (array $v): float => $a($v) + $b($v),
            '-' => static fn (array $v): float => $a($v) - $b($v),
            '*' => static fn (array $v): float => $a($v) * $b($v),
            '/' => static fn (array $v): float => fdiv($a($v), $b($v)),
            default => static fn (array $v): float => fmod($a($v), $b($v)),
        };
    }

    /** Keeps track of what multiplies `base` through products and quotients: `base * a / b` → `a / b`. */
    private static function coefficient(string $operator, Node $left, Node $right): ?\Closure
    {
        if ($operator === '*' && $right->coefficient !== null && !$left->readsValue) {
            [$left, $right] = [$right, $left];
        }
        if ($left->coefficient === null || $right->readsValue || !in_array($operator, ['*', '/'], true)) {
            return null;
        }

        return self::operation($operator, $left->coefficient, $right->run);
    }

    /** `x ** y` without PHP's deprecation notice for a negative power of zero. */
    private static function power(float $x, float $y): float
    {
        return $x === 0.0 && $y < 0.0 ? INF : $x ** $y;
    }
}
