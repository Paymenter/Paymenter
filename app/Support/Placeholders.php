<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Stringable;

class Placeholders
{
    private const PATTERN = '/\{\{\s*\$([a-zA-Z_][a-zA-Z0-9_]*(?:(?:->|\.)[a-zA-Z_][a-zA-Z0-9_]*)*)\s*\}\}/';

    /**
     * Replace `{{ $name }}` and `{{ $model->relation->attribute }}` placeholders with escaped values.
     * Text written by admins goes through here instead of the Blade compiler, so it can't run PHP.
     */
    public static function fill(string $template, array $data): string
    {
        return preg_replace_callback(self::PATTERN, function (array $match) use ($data) {
            $value = self::resolve($match[1], $data);

            if (is_bool($value)) {
                $value = $value ? '1' : '0';
            }

            return is_scalar($value) || $value instanceof Stringable ? e((string) $value) : '';
        }, $template) ?? '';
    }

    private static function resolve(string $path, array $data): mixed
    {
        $segments = preg_split('/->|\./', $path);
        $current = $data[array_shift($segments)] ?? null;

        foreach ($segments as $segment) {
            if (is_array($current)) {
                $current = $current[$segment] ?? null;
            } elseif ($current instanceof Model) {
                // Hidden attributes (password hashes, 2FA secrets) stay out of the output
                if (in_array($segment, $current->getHidden(), true)) {
                    return null;
                }
                $current = $current->getAttribute($segment);
            } else {
                return null;
            }
        }

        return $current;
    }
}
