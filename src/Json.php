<?php

declare(strict_types=1);

namespace Dbsnag;

use Closure;
use Dbsnag\Find\Patterns;

/**
 * Walks through JSON as it is written and exchanges single values. Reading and writing it anew would change the rest:
 * 1.0 becomes 1, long numbers lose digits, {} becomes [].
 */
final class Json
{
    private const string TOKEN = '/\G\s*(?:(?<string>"[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+")|(?<number>-?\d[\d.eE+-]*)|(?<word>true|false|null)|(?<sign>[{}\[\]:,]))\s*/s';

    /** Fields of an object whose name can't be shown or that differ in every row all get this path. */
    public const string ANY = '*';

    /**
     * @param  Closure(string $path, string $name, string $of, string $value, bool $isNumber): ?string  $each  gets each text and
     *                                                                                                         whole number, and gives a new one or null
     * @param  string  $name  what the JSON itself is called
     */
    public static function map(string $json, string $name, Closure $each): string
    {
        $out = '';
        $offset = 0;
        /** @var list<array{path: string, name: string, of: string, isObject: bool}> $open */
        $open = [];
        $path = '';
        $of = '';
        $isKey = false;
        while (preg_match(self::TOKEN, $json, $token, PREG_UNMATCHED_AS_NULL, $offset) === 1) {
            $offset += strlen($token[0]);
            $written = trim($token[0], " \n\r\t");
            $inside = $open[count($open) - 1] ?? null;
            if (isset($token['sign'])) {
                if ($written === '{' || $written === '[') {
                    $open[] = $inside = ['path' => $path, 'name' => $name, 'of' => $of, 'isObject' => $written === '{'];
                } elseif ($written === '}' || $written === ']') {
                    array_pop($open);
                }
                if ($inside !== null && in_array($written, ['{', '[', ','], true)) {
                    $isKey = $inside['isObject'];
                    if (! $isKey) {
                        $path = self::join($inside['path'], self::ANY);
                        [$name, $of] = [$inside['name'], $inside['of']];
                    }
                }
            } elseif ($isKey && isset($token['string']) && $inside !== null) {
                $isKey = false;
                $key = self::read($token['string']);
                $isName = $key !== '' && mb_strlen($key) <= 64 && ! ctype_digit($key) && Patterns::in($key) === [];
                if (! $isName && Patterns::in($key) !== []) {
                    $new = $each(self::join($inside['path'], '{key}'), 'key', $inside['name'], $key, false);
                    $written = $new === null ? $written : self::write($new);
                }
                $path = self::join($inside['path'], $isName ? $key : self::ANY);
                [$name, $of] = $isName ? [$key, $inside['name']] : [$inside['name'], $inside['of']];
            } elseif (isset($token['string'])) {
                $new = $each($path, $name, $of, self::read($token['string']), false);
                $written = $new === null ? $written : self::write($new);
            } elseif (isset($token['number']) && ctype_digit($written)) {
                $new = $each($path, $name, $of, $written, true);
                // 0123 would be no number.
                $written = $new === null ? $written : (ctype_digit($new) ? (ltrim($new, '0') ?: '0') : self::write($new));
            }
            $out .= $written === trim($token[0], " \n\r\t") ? $token[0] : str_replace("\0", $written, (string) preg_replace('/^(\s*).*?(\s*)$/s', "$1\0$2", $token[0]));
        }

        return $offset === strlen($json) ? $out : throw new Problem('This JSON is damaged.');
    }

    /** Whether a text is an object or a list. A single number or word is a value like any other. */
    public static function is(string $value): bool
    {
        return in_array(ltrim($value)[0] ?? '', ['{', '['], true) && json_validate($value);
    }

    private static function join(string $path, string $name): string
    {
        return $path === '' ? $name : "$path.$name";
    }

    private static function read(string $written): string
    {
        $value = json_decode($written);

        return is_string($value) ? $value : throw new Problem('This JSON is damaged.');
    }

    private static function write(string $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }
}
