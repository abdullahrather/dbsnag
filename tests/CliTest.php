<?php

declare(strict_types=1);

namespace Dbsnag\Tests;

use Dbsnag\Cli;
use PHPUnit\Framework\TestCase;

final class CliTest extends TestCase
{
    /** @return array{int, string, string} exit code, output, errors */
    private function run_cli(string ...$arguments): array
    {
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        self::assertIsResource($out);
        self::assertIsResource($err);
        $code = (new Cli($out, $err))->run(array_values($arguments));

        return [$code, (string) stream_get_contents($out, offset: 0), (string) stream_get_contents($err, offset: 0)];
    }

    public function test_without_arguments_it_shows_the_help(): void
    {
        [$code, $out] = $this->run_cli();

        self::assertSame(0, $code);
        self::assertStringContainsString('Usage: dbsnag', $out);
        self::assertSame($out, $this->run_cli('--help')[1]);
    }

    public function test_it_knows_its_version(): void
    {
        self::assertMatchesRegularExpression('/^dbsnag \S+\n$/', $this->run_cli('--version')[1]);
    }

    public function test_an_unknown_command_is_an_error(): void
    {
        self::assertSame([2, '', "I don't know \"cpoy\". See dbsnag --help.\n"], $this->run_cli('cpoy'));
    }
}
