<?php

declare(strict_types=1);

namespace Dbsnag;

/** What stands behind the command. */
final readonly class Options
{
    /** @param non-empty-list<Address> $addresses */
    private function __construct(public array $addresses, public int $rows, public string $settings, public bool $isSaved, public bool $isReplaced, public ?string $report) {}

    /**
     * @param  list<string>  $arguments
     * @param  non-empty-list<string>  $variables  where the addresses are when they aren't given
     * @param  string  $switch  the only option without a value that this command has
     */
    public static function parse(array $arguments, array $variables, string $switch): self
    {
        $given = ['rows' => '10000', 'settings' => null, 'report' => null];
        $isOn = false;
        $addresses = [];
        foreach ($arguments as $argument) {
            if (preg_match('/^--(rows=\d{1,12}|settings=.+|report=.+\.(?:json|html))$/D', $argument, $match) === 1) {
                [$name, $value] = explode('=', $match[1], 2);
                $given[$name] = $value;
            } elseif ($argument === $switch) {
                $isOn = true;
            } elseif (str_starts_with($argument, '-') || count($addresses) === count($variables)) {
                // Not repeated here, because it could be an address with a password.
                throw new Problem('I expect '.(count($variables) === 1 ? 'one address' : 'two addresses').' and maybe options such as --rows=10000. See dbsnag --help.');
            } else {
                $addresses[] = $argument;
            }
        }
        if ($given['settings'] !== null && ! ($isOn && $switch === '--save') && ! is_file($given['settings'])) {
            throw new Problem("There is no file {$given['settings']}.");
        }
        $report = $given['report'];
        // Better now than after a long copy
        if ($report !== null && ! (is_file($report) ? is_writable($report) : is_dir(dirname($report)) && is_writable(dirname($report)))) {
            throw new Problem("I can't write the file $report.");
        }
        $found = [];
        foreach ($variables as $i => $variable) {
            $found[] = Address::parse($addresses[$i] ?? (getenv($variable) ?: throw new Problem("Which database? Give its address or set $variable. See dbsnag --help.")));
        }

        return new self($found, $given['rows'] === '0' ? PHP_INT_MAX : (int) $given['rows'], $given['settings'] ?? 'dbsnag.json', $isOn && $switch === '--save', $isOn && $switch === '--replace', $report);
    }
}
