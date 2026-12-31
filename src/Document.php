<?php

declare(strict_types=1);

namespace Dbsnag;

use Dbsnag\Find\Finding;
use Dbsnag\Find\Question;
use Dbsnag\Find\Scan;
use Dbsnag\Prove\Proof;

/** The report as a file: JSON for programs, HTML for people. Holds names of tables and columns, but no value. */
final readonly class Document
{
    private const string STYLE = <<<'CSS'
        :root{color-scheme:light dark;--ink:#10231f;--soft:#5b6f6a;--back:#f4f8f7;--card:#fff;--line:#dbe6e3;--teal:#0b8272;--bad:#b3261e;--ask:#8a5a00}
        @media(prefers-color-scheme:dark){:root{--ink:#e4efec;--soft:#93a9a3;--back:#0c1614;--card:#13211e;--line:#223732;--teal:#3fd0bb;--bad:#ff8a80;--ask:#f0b95a}}
        *{box-sizing:border-box}body{margin:0;background:var(--back);color:var(--ink);font:16px/1.5 system-ui,sans-serif}main{max-width:64rem;margin:0 auto;padding:2.5rem 1.25rem 4rem}
        h1{font-size:1.75rem;line-height:1.2;margin:0 0 .25rem}h2{font-size:1.125rem;margin:2.5rem 0 .75rem}p{margin:.25rem 0}.soft{color:var(--soft)}.clean{color:var(--teal)}.left{color:var(--bad)}.open{color:var(--ask)}
        .wide{overflow-x:auto;background:var(--card);border:1px solid var(--line);border-radius:.75rem}table{border-collapse:collapse;width:100%;font-size:.9375rem}
        th,td{text-align:left;vertical-align:top;padding:.6rem .9rem;border-top:1px solid var(--line)}thead th{border-top:0;color:var(--soft);font-weight:500}tbody th{font-weight:600}td.number,th.number{text-align:right;font-variant-numeric:tabular-nums}
        CSS;

    /** @param array<string, mixed> $data */
    private function __construct(private array $data) {}

    /**
     * @param  array<string, string>  $links  still to be confirmed
     * @param  array<string, int>  $copied  rows of each table in the copy
     * @param  list<string>  $silent  columns to search as texts in which nothing was found
     */
    public static function of(string $database, Scan $scan, array $links, array $copied = [], ?Proof $proof = null, array $silent = []): self
    {
        $place = static fn (Finding|Question $at): array => ['table' => $at->table, 'column' => $at->column, 'path' => $at->path];

        return new self([
            'database' => $database,
            'result' => match (true) {
                $scan->questions !== [] || $links !== [] => 'open questions',
                $proof === null => 'scanned',
                default => $proof->isClean() ? 'clean' : 'real values left',
            },
            'findings' => array_map(static fn (Finding $finding): array => [...$place($finding), 'kind' => $finding->kind->value, 'certainty' => $finding->certainty->value, 'inside' => $finding->inside, 'reason' => $finding->reason], $scan->findings),
            'questions' => array_map(static fn (Question $question): array => [...$place($question), 'reason' => $question->reason], $scan->questions),
            'links' => array_map(static fn (string $from, string $to): array => ['from' => $from, 'to' => $to], array_keys($links), $links),
            'tables' => array_map(static fn (string $table, array $rows): array => ['table' => $table, 'rows' => $rows['all'], 'looked_at' => $rows['read'], 'copied' => $copied[$table] ?? null], array_map(strval(...), array_keys($scan->rows)), $scan->rows),
            'left' => array_map(static fn (string $where, int $number): array => ['place' => $where, 'number' => $number], array_keys($proof?->left() ?? []), $proof?->left() ?? []),
            'allowed' => array_map(static fn (string $where, string $reason): array => ['place' => $where, 'reason' => $reason], array_keys($proof?->allowed() ?? []), $proof?->allowed() ?? []),
            'replaced' => array_map(static fn (string $kind, array $count): array => ['kind' => $kind, 'number' => $count['all'], 'unchanged' => $count['same']], array_keys($proof->counts ?? []), $proof->counts ?? []),
            'nothing_found_in' => $silent,
        ]);
    }

    public function write(string $file): void
    {
        if (@file_put_contents($file, str_ends_with($file, '.html') ? $this->html() : $this->json()) === false) {
            throw new Problem("I can't write the file $file.");
        }
    }

    public function json(): string
    {
        return json_encode($this->data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)."\n";
    }

    public function html(): string
    {
        [$class, $title] = match ($this->data['result']) {
            'clean' => ['clean', 'No replaced value is left in the copy'],
            'real values left' => ['left', "This copy still holds personal data. Don't pass it on."],
            'open questions' => ['open', 'Some questions are still open'],
            default => ['', 'What was found'],
        };
        $html = '<h1 class="'.$class.'">'.self::text($title).'</h1><p class="soft">Database '.self::text($this->data['database']).', checked with dbsnag. This report holds no values.</p>'
            .$this->table('left', 'Real values left in the copy', ['place' => 'Column', 'number' => 'Values'])
            .$this->table('allowed', 'Real values that may stay', ['place' => 'Column', 'reason' => 'Why'])
            .$this->table('questions', 'Only a person can say whether these hold personal data', ['table' => 'Table', 'column' => 'Column', 'reason' => 'Why'])
            .$this->table('links', 'Links to confirm', ['from' => 'Column', 'to' => 'Points to'])
            .$this->table('findings', 'Personal data', ['table' => 'Table', 'column' => 'Column', 'kind' => 'Kind', 'certainty' => 'Certainty', 'reason' => 'Why'])
            .$this->table('replaced', 'Replaced', ['kind' => 'Kind', 'number' => 'Values', 'unchanged' => 'Came out the same'])
            .$this->table('tables', 'Tables', ['table' => 'Table', 'rows' => 'Rows', 'looked_at' => 'Looked at', 'copied' => 'Copied']);

        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>dbsnag report</title><style>'.self::STYLE."</style></head><body><main>$html</main></body></html>\n";
    }

    /** @param non-empty-array<string, string> $columns */
    private function table(string $name, string $title, array $columns): string
    {
        $rows = $this->data[$name];
        if (! is_array($rows) || $rows === []) {
            return '';
        }
        $body = $head = '';
        foreach ($columns as $column => $label) {
            $first = $rows[array_key_first($rows)];
            $head .= '<th scope="col"'.(is_array($first) && is_int($first[$column] ?? null) ? ' class="number"' : '').">$label</th>";
        }
        foreach ($rows as $row) {
            $body .= '<tr>';
            foreach (array_keys($columns) as $i => $column) {
                $value = is_array($row) ? $row[$column] ?? '' : '';
                $text = self::text($value).($column === 'column' && is_array($row) && ($row['path'] ?? null) !== null ? ' › '.self::text($row['path']) : '').($column === 'kind' && is_array($row) && ($row['inside'] ?? false) === true ? ' in texts' : '');
                $body .= $i === 0 ? "<th scope=\"row\">$text</th>" : (is_int($value) ? "<td class=\"number\">$text</td>" : "<td>$text</td>");
            }
            $body .= '</tr>';
        }

        return "<h2>$title</h2><div class=\"wide\" tabindex=\"0\" role=\"region\" aria-label=\"$title\"><table><thead><tr>$head</tr></thead><tbody>$body</tbody></table></div>";
    }

    private static function text(mixed $value): string
    {
        return htmlspecialchars(is_scalar($value) ? (string) $value : '', ENT_QUOTES | ENT_SUBSTITUTE);
    }
}
