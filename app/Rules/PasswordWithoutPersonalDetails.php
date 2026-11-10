<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Rejects a password that contains the person's email, the part of the
 * email before the @, or any word of their name that is three letters or
 * longer. The browser checklist applies the same rule while typing.
 */
class PasswordWithoutPersonalDetails implements ValidationRule
{
    private const MINIMUM_PART_LENGTH = 3;

    public function __construct(
        private readonly ?string $name = null,
        private readonly ?string $email = null,
    ) {}

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $password = mb_strtolower((string) $value);

        foreach ($this->personalParts() as $part) {
            if (str_contains($password, $part)) {
                $fail(__('The password must not contain your name or email.'));

                return;
            }
        }
    }

    /**
     * @return array<int, string>
     */
    private function personalParts(): array
    {
        $parts = [];
        $email = mb_strtolower(trim((string) $this->email));

        if ($email !== '') {
            $parts[] = $email;
            $parts[] = strstr($email, '@', true) ?: $email;
        }

        foreach (preg_split('/\s+/u', mb_strtolower(trim((string) $this->name))) ?: [] as $word) {
            $parts[] = $word;
        }

        return array_values(array_filter(
            array_unique($parts),
            fn (string $part): bool => mb_strlen($part) >= self::MINIMUM_PART_LENGTH,
        ));
    }
}
