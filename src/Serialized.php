<?php

declare(strict_types=1);

namespace Dbsnag;

use Closure;

/**
 * Walks through values that PHP's serialize() wrote, as WordPress and many others keep them, and exchanges texts in them.
 * The length of each text stands in front of it, so replacing one without that would make the whole value unreadable.
 * unserialize() is never used: it could run code of the application.
 */
final class Serialized
{
    /** Deeper than any application goes */
    private const int DEPTH = 200;

    private int $at = 0;

    /** @param Closure(string $name, string $of, string $text): string $each */
    private function __construct(private readonly string $value, private readonly Closure $each) {}

    /**
     * @param  Closure(string $name, string $of, string $text): string  $each  gets each text with the key it stands under, and the key above that
     * @param  string  $name  what the whole value is called
     * @return string|null null when it isn't such a value, or a damaged one
     */
    public static function map(string $value, string $name, Closure $each): ?string
    {
        // A single text or number is written by hardly anybody, and an ordinary text could look like it.
        if (preg_match('/^(?:a:\d+:\{|O:\d+:")/', $value) !== 1) {
            return null;
        }
        $walk = new self($value, $each);
        $new = $walk->next($name, '', 0);

        return $walk->at === strlen($value) ? $new : null;
    }

    private function next(string $name, string $of, int $depth): ?string
    {
        if ($depth > self::DEPTH) {
            return null;
        }
        // Nothing, yes or no, numbers and references
        $plain = $this->take('/\G(?:N|b:[01]|i:[+-]?\d+|d:[^;"{}]+|[rR]:\d+);/');
        if ($plain !== null) {
            return $plain[0];
        }
        $text = $this->text('s', ';');
        if ($text !== null) {
            // Some applications put one such value into another.
            return self::write(self::map($text, $name, $this->each) ?? ($this->each)($name, $of, $text));
        }
        $text = $this->text('E', ';');
        if ($text !== null) {
            return 'E:'.strlen($text).":\"$text\";";
        }
        $class = '';
        $isObject = ($this->value[$this->at] ?? '') === 'O';
        if ($isObject) {
            $text = $this->text('O', ':');
            if ($text === null) {
                return null;
            }
            $class = 'O:'.strlen($text).":\"$text\":";
        }
        $head = $this->take($isObject ? '/\G(\d+):\{/' : '/\Ga:(\d+):\{/');
        if ($head === null) {
            return null;
        }
        $new = $class.$head[0];
        for ($i = 0; $i < (int) $head[1]; $i++) {
            $key = $this->take('/\Gi:-?\d+;/');
            if ($key !== null) {
                $new .= $key[0];
                [$itsName, $itsOf] = [$name, $of];
            } else {
                $text = $this->text('s', ';');
                if ($text === null) {
                    return null;
                }
                $new .= self::write($isObject ? $text : ($this->each)('', $name, $text));
                // Private fields have their class in front, between two zero bytes.
                [$itsName, $itsOf] = [substr($text, (int) strrpos("\0$text", "\0")), $name];
            }
            $value = $this->next($itsName, $itsOf, $depth + 1);
            if ($value === null) {
                return null;
            }
            $new .= $value;
        }

        return $this->take('/\G\}/') === null ? null : "$new}";
    }

    /** @return array<string>|null */
    private function take(string $pattern): ?array
    {
        if (preg_match($pattern, $this->value, $match, 0, $this->at) !== 1) {
            return null;
        }
        $this->at += strlen($match[0]);

        return $match;
    }

    /** Reads s:4:"Anna"; and the like. */
    private function text(string $sign, string $end): ?string
    {
        $before = $this->at;
        $head = $this->take("/\\G$sign:(\\d{1,12}):\"/");
        if ($head !== null) {
            $length = (int) $head[1];
            if (substr($this->value, $this->at + $length, 2) === "\"$end") {
                $text = substr($this->value, $this->at, $length);
                $this->at += $length + 2;

                return $text;
            }
        }
        $this->at = $before;

        return null;
    }

    private static function write(string $text): string
    {
        return 's:'.strlen($text).":\"$text\";";
    }
}
