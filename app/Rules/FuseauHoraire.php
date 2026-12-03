<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use DateTimeZone;
use Illuminate\Contracts\Validation\ValidationRule;

/** Identifiant de fuseau horaire IANA valide (Europe/Paris, Asia/Tokyo, UTC…). */
final class FuseauHoraire implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! in_array($value, DateTimeZone::listIdentifiers(), true)) {
            $fail('stores.error_timezone')->translate();
        }
    }
}
