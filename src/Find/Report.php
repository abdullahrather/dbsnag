<?php

declare(strict_types=1);

namespace Dbsnag\Find;

use Dbsnag\Prove\Proof;

/** What a scan found, for people to read. */
final readonly class Report
{
    public static function text(Scan $scan): string
    {
        $lines = [];
        foreach ($scan->findings as $finding) {
            $lines[$finding->table][] = [
                $finding->column.($finding->path === null ? '' : " › $finding->path"),
                $finding->kind->value.($finding->inside ? ' in texts' : ''),
                $finding->certainty->value,
                $finding->reason,
            ];
        }
        $all = array_merge(...array_values($lines));
        $widths = array_map(static fn (int $i): int => max([0, ...array_map(static fn (array $line): int => mb_strwidth($line[$i]), $all)]), [0, 1, 2]);

        $text = '';
        foreach ($lines as $table => $found) {
            $text .= self::clean((string) $table)."\n";
            foreach ($found as $line) {
                foreach ($widths as $i => $width) {
                    $line[$i] = self::clean($line[$i]).str_repeat(' ', $width - mb_strwidth($line[$i]));
                }
                $text .= '  '.implode('  ', $line)."\n";
            }
            $text .= "\n";
        }

        $sure = count(array_filter($scan->findings, static fn (Finding $finding): bool => $finding->certainty !== Certainty::Possible));
        $tables = self::number(count($scan->rows), 'table');
        $text .= $scan->findings === []
            ? "No personal data found in $tables.\n"
            : 'Personal data in '.self::number($sure, 'place').' of '.$tables.', '.(count($scan->findings) - $sure)." more to look at.\n";
        if ($scan->questions !== []) {
            $text .= "\nOnly you can say whether these hold personal data:\n";
            foreach ($scan->questions as $question) {
                $text .= '  '.self::clean($question->table.'.'.$question->column.($question->path === null ? '' : " › $question->path").': '.$question->reason)."\n";
            }
            $text .= "\n";
        }
        foreach ($scan->rows as $table => $rows) {
            if ($rows['read'] < $rows['all']) {
                $text .= 'Of '.self::clean((string) $table).", {$rows['read']} of {$rows['all']} rows were looked at. --rows=0 looks at all of them.\n";
            }
        }

        return $text;
    }

    /** @param array<string, string> $links */
    public static function links(array $links): string
    {
        $text = $links === [] ? '' : "\nThese look like links to another table. In the settings, take away the ? where that is right, or write \"no\":\n";
        foreach ($links as $from => $to) {
            $text .= '  '.self::clean("$from -> $to")."\n";
        }

        return $text;
    }

    /** @param list<string> $silent columns to search as texts in which nothing was found */
    public static function proof(Proof $proof, array $silent): string
    {
        $text = '';
        foreach ($proof->left() as $place => $number) {
            $text .= '  '.self::clean($place).': '.self::number($number, 'real value')."\n";
        }
        foreach ($proof->unchanged() as $kind => $number) {
            $text .= "  $kind: $number of {$proof->counts[$kind]['all']} values came out as they were\n";
        }
        if (! $proof->isClean()) {
            $text .= "This copy still holds personal data. Don't pass it on.\n";
        }
        foreach ($proof->allowed() as $place => $reason) {
            $text .= '  '.self::clean("$place: real values may stay here, because $reason")."\n";
        }
        foreach ($silent as $place) {
            $text .= '  '.self::clean($place).": searched as a text, as you said, but nothing was found. If people are in it, say \"filler\".\n";
        }
        $replaced = array_sum(array_map(static fn (array $count): int => $count['all'], $proof->counts));

        return $text.($proof->isClean() ? ($proof->allowed() === [] ? "None of the $replaced real values that were replaced is in the copy." : "None of the $replaced real values that were replaced is anywhere else in the copy.")." What you said to keep was copied as it is.\n" : '');
    }

    private static function number(int $number, string $what): string
    {
        return "$number $what".($number === 1 ? '' : 's');
    }

    /** Names come from the database and could steer the terminal. */
    public static function clean(string $name): string
    {
        return (string) preg_replace('/[\p{Cc}\p{Cf}]/u', '?', mb_scrub($name));
    }
}
