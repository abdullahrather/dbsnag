<?php

declare(strict_types=1);

namespace Dbsnag;

/** What stands behind the command. */
final readonly class Options
{
    /** @param non-empty-list<Address> $addresses */
    private function __construct(public array $addresses, public int $rows, public string $settings, public bool $isSaved, public ?string $report) {}

    /**
     * @param  list<string>  $arguments
     * @param  non-empty-list<string>  $variables  where the addresses are when they aren't given
     */
    public static function parse(array $arguments, array $variables, bool $canSave): self
    {
        $given = ['rows' => '10000', 'settings' => 'dbsnag.json', 'report' => null];
        $isSaved = false;
        $addresses = [];
        foreach ($arguments as $argument) {
            if (preg_match('/^--(rows=\d{1,12}|settings=.+|report=.+\.(?:json|html))$/D', $argument, $match) === 1) {
                [$name, $value] = explode('=', $match[1], 2);
                $given[$name] = $value;
            } elseif ($canSave && $argument === '--save') {
                $isSaved = true;
            } elseif (str_starts_with($argument, '-') || count($addresses) === count($variables)) {
                // Not repeated here, because it could be an address with a password.
                throw new Problem('I expect '.(count($variables) === 1 ? 'one address' : 'two addresses').' and maybe options such as --rows=10000. See dbsnag --help.');
            } else {
                $addresses[] = $argument;
            }
        }
        if ($given['settings'] !== 'dbsnag.json' && ! $isSaved && ! is_file((string) $given['settings'])) {
            throw new Problem("There is no file {$given['settings']}.");
        }
        $found = [];
        foreach ($variables as $i => $variable) {
            $found[] = Address::parse($addresses[$i] ?? (getenv($variable) ?: throw new Problem("Which database? Give its address or set $variable. See dbsnag --help.")));
        }

        return new self($found, $given['rows'] === '0' ? PHP_INT_MAX : (int) $given['rows'], (string) $given['settings'], $isSaved, $given['report']);
    }
}
