<?php

namespace App\Services;

class MfaTotp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function secret(int $bytes = 20): string
    {
        return $this->base32Encode(random_bytes($bytes));
    }

    public function provisioningUri(string $secret, string $email): string
    {
        $label = rawurlencode(config('app.name').':'.$email);

        return "otpauth://totp/{$label}?secret={$secret}&issuer=".rawurlencode(config('app.name')).'&algorithm=SHA1&digits=6&period=30';
    }

    public function verify(string $secret, string $code, ?int $time = null): bool
    {
        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $key = $this->base32Decode($secret);
        $counter = intdiv($time ?? time(), 30);

        foreach ([-1, 0, 1] as $window) {
            $binaryCounter = pack('N2', 0, $counter + $window);
            $hash = hash_hmac('sha1', $binaryCounter, $key, true);
            $offset = ord($hash[19]) & 0x0f;
            $value = unpack('N', substr($hash, $offset, 4))[1] & 0x7fffffff;
            $expected = str_pad((string) ($value % 1_000_000), 6, '0', STR_PAD_LEFT);

            if (hash_equals($expected, $code)) {
                return true;
            }
        }

        return false;
    }

    private function base32Encode(string $data): string
    {
        $bits = '';
        foreach (str_split($data) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        $output = '';
        foreach (str_split($bits, 5) as $chunk) {
            $output .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $output;
    }

    private function base32Decode(string $encoded): string
    {
        $bits = '';
        foreach (str_split(strtoupper(rtrim($encoded, '='))) as $char) {
            $index = strpos(self::ALPHABET, $char);
            if ($index === false) {
                throw new \InvalidArgumentException('Invalid base32 secret.');
            }
            $bits .= str_pad(decbin($index), 5, '0', STR_PAD_LEFT);
        }

        $bytes = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $bytes .= chr(bindec($chunk));
            }
        }

        return $bytes;
    }
}
