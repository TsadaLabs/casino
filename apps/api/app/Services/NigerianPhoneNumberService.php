<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class NigerianPhoneNumberService
{
    public function normalize(string $value): string
    {
        $digits = preg_replace('/\D+/', '', trim($value)) ?? '';

        if (str_starts_with($digits, '234')) {
            $nationalNumber = substr($digits, 3);
        } elseif (str_starts_with($digits, '0')) {
            $nationalNumber = substr($digits, 1);
        } else {
            $nationalNumber = $digits;
        }

        if (! preg_match('/^[789][0-9]{9}$/', $nationalNumber)) {
            throw ValidationException::withMessages([
                'identifier' => ['Enter a valid Nigerian phone number.'],
            ]);
        }

        return '+234'.$nationalNumber;
    }
}
