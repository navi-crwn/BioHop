<?php

namespace Hop\Bio\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A date the database can keep: its timestamps run from 1970 to January 2038, and MariaDB refuses the whole save outside of it. */
class StorableDate implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $time = is_string($value) ? strtotime($value) : false;
        if ($time !== false && ($time < 86400 || $time >= gmmktime(0, 0, 0, 1, 1, 2038))) {
            $fail(__('Choose a date between 1970 and 2037.'));
        }
    }
}
