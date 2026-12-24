<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class Domain implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Labels of letters, digits and inner hyphens (Unicode letters allowed for IDNs), then a letter or punycode TLD
        if (!is_string($value) || !preg_match('/^(?=.{1,253}\.?$)(?:[\p{L}\p{N}](?:[\p{L}\p{N}-]{0,61}[\p{L}\p{N}])?\.)+(?:\p{L}{2,63}|xn--[a-z0-9-]{1,59})\.?$/iu', $value)) {
            $fail('The :attribute is not a valid domain.');
        }
    }
}
