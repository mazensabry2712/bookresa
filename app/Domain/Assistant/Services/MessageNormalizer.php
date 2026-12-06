<?php

namespace App\\Domain\\Assistant\\Services;

final class MessageNormalizer
{
    public function normalize(string $message): string
    {
        $normalized = trim($message);

        $normalized = strtr($normalized, [
            '٠' => '0',
            '١' => '1',
            '٢' => '2',
            '٣' => '3',
            '٤' => '4',
            '٥' => '5',
            '٦' => '6',
            '٧' => '7',
            '٨' => '8',
            '٩' => '9',
            '۰' => '0',
            '۱' => '1',
            '۲' => '2',
            '۳' => '3',
            '۴' => '4',
            '۵' => '5',
            '۶' => '6',
            '۷' => '7',
            '۸' => '8',
            '۹' => '9',
        ]);

        $normalized = preg_replace('/[\\x{064B}-\\x{065F}\\x{0670}\\x{0640}]/u', '', $normalized) ?? $normalized;
        $normalized = strtr($normalized, [
            'أ' => 'ا',
            'إ' => 'ا',
            'آ' => 'ا',
            'ى' => 'ي',
        ]);
        $normalized = preg_replace('/\\s+/u', ' ', $normalized) ?? $normalized;

        return mb_strtolower(trim($normalized), 'UTF-8');
    }
}
