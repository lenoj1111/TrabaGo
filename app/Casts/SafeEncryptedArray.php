<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * AES-256 encrypted JSON array cast with backward-compatible decryption for legacy plaintext JSON rows.
 */
class SafeEncryptedArray implements CastsAttributes
{
    private function hasEncrypter(): bool
    {
        return function_exists('app') && app() && app()->bound('encrypter');
    }

    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_array($value)) {
            return $value;
        }

        $raw = (string) $value;

        if ($this->hasEncrypter()) {
            try {
                $decrypted = Crypt::decryptString($raw);
                $decoded = json_decode($decrypted, true);
                return is_array($decoded) ? $decoded : null;
            } catch (DecryptException) {
                // Fall through to legacy plaintext JSON
            }
        }

        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        if (!$this->hasEncrypter()) {
            if (is_string($value)) {
                return $value;
            }
            $json = json_encode($value, JSON_UNESCAPED_UNICODE);
            return $json === false ? '[]' : $json;
        }

        if (is_string($value)) {
            // If already encrypted, keep as-is
            try {
                Crypt::decryptString($value);
                return $value;
            } catch (DecryptException) {
                $decoded = json_decode($value, true);
                $json = is_array($decoded) ? json_encode($decoded, JSON_UNESCAPED_UNICODE) : $value;
                return Crypt::encryptString($json);
            }
        }

        $json = json_encode($value, JSON_UNESCAPED_UNICODE);

        return Crypt::encryptString($json === false ? '[]' : $json);
    }
}
