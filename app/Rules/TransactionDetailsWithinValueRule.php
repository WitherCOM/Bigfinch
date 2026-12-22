<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class TransactionDetailsWithinValueRule implements ValidationRule
{
    public function __construct(private readonly mixed $transactionValue) {}

    /**
     * Sum of the detail values, rounded to cents to avoid float noise.
     *
     * @param  array<int|string, array{name?: mixed, value?: mixed}>|null  $details
     */
    public static function sum(?array $details): float
    {
        return round(collect($details)->sum(fn ($detail) => (float) ($detail['value'] ?? 0)), 2);
    }

    /**
     * @param  Closure(string):PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value) || ! is_numeric($this->transactionValue)) {
            return;
        }

        if (self::sum($value) > round((float) $this->transactionValue, 2)) {
            $fail(__('The transaction details cannot exceed the transaction value.'));
        }
    }
}
