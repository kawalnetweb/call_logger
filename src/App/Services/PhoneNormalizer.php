<?php

namespace Lefroy\CallLogger\App\Services;

class PhoneNormalizer
{
    /**
     * "+91 98765-43210", "098765 43210" and "9876543210" all become
     * ['phone' => '919876543210', 'last10' => '9876543210'].
     * Short numbers (service codes) are kept as dialled.
     *
     * @return array{phone:string, last10:string}
     */
    public static function normalize(string $raw): array
    {
        $digits = preg_replace('/\D/', '', $raw);
        $digits = ltrim($digits, '0');
        $code = (string) config('call-logger.country_code', '91');

        if (strlen($digits) === 10) {
            $digits = $code . $digits;
        }

        return [
            'phone'  => substr($digits, 0, 20),
            'last10' => strlen($digits) >= 10 ? substr($digits, -10) : $digits,
        ];
    }
}
