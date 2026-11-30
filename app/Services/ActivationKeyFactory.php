<?php

namespace App\Services;

use RuntimeException;

class ActivationKeyFactory
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function generate(): string
    {
        $key = '';
        for ($index = 0; $index < 32; $index++) {
            $key .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return implode('-', str_split($key, 4));
    }

    public function digest(string $key): string
    {
        $pepper = (string) config('license.activation_pepper');
        if (strlen($pepper) < 32) {
            throw new RuntimeException('Activation key pepper is not configured.');
        }

        return hash_hmac('sha256', strtoupper(str_replace('-', '', trim($key))), $pepper);
    }

    public function mask(string $key): array
    {
        $plain = str_replace('-', '', $key);

        return ['prefix' => substr($plain, 0, 4), 'suffix' => substr($plain, -4)];
    }
}
