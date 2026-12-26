<?php

declare(strict_types=1);

namespace AppDimens\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Runs the PHP examples of the documentation, so that they never lie. */
final class DocsTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function examples(): iterable
    {
        foreach (['README.md', 'docs/CSS.md', 'docs/CUSTOM.md'] as $file) {
            preg_match_all('/^```php\n(.*?)^```/ms', (string) file_get_contents(__DIR__ . "/../../$file"), $m);
            foreach ($m[1] as $i => $code) {
                yield "$file #$i" => [$code];
            }
        }
    }

    #[DataProvider('examples')]
    public function testExample(string $code): void
    {
        ob_start();
        try {
            eval($code);
        } finally {
            $output = (string) ob_get_clean();
        }
        self::assertStringNotContainsString('/* appdimens:', $output);
        self::assertSame(str_contains($code, 'echo'), $output !== '');
    }

    public function testTheVersionIsTheSameEverywhere(): void
    {
        $version = \AppDimens\Version::NUMBER;
        self::assertStringContainsString("\n## $version", (string) file_get_contents(__DIR__ . '/../../CHANGELOG.md'));
        self::assertStringContainsString("version $version,", (string) file_get_contents(__DIR__ . '/../../LLMS.txt'));
    }
}
