<?php

namespace App\Support;

/** Changes values in the text of a .env file and keeps the rest of it. */
class EnvFile
{
    /** @param array<string, string> $values */
    public static function with(string $text, array $values): string
    {
        foreach ($values as $key => $value) {
            $line = "{$key}=".self::quote($value);
            // Also where the example has it as a comment.
            $text = (string) preg_replace_callback('/^(?:# ?)?'.preg_quote($key, '/').'=.*$/m', fn () => $line, $text, 1, $count);
            if ($count === 0) {
                $text = rtrim($text)."\n{$line}\n";
            }
        }

        return $text;
    }

    private static function quote(string $value): string
    {
        return preg_match('/^[A-Za-z0-9_.:\/@+-]*$/D', $value) === 1 ? $value : '"'.addcslashes($value, '\\"$').'"';
    }
}
