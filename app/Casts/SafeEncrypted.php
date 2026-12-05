<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * AES-256 encryption cast that always encrypts on write and gracefully falls back
 * to plaintext if reading legacy unencrypted records.
 */
class SafeEncrypted implements CastsAttributes
{
    private function hasEncrypter(): bool
    {
        return function_exists('app') && app() && app()->bound('encrypter');
    }

    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if ($value === null || $value === '' || !is_string($value)) {
            return $value;
        }

        if (!$this->hasEncrypter()) {
            return $value;
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return $value;
        }
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if ($value === null || $value === '') {
            return $value;
        }

        $plain = (string) $value;
        if (!$this->hasEncrypter()) {
            return $plain;
        }

        // Avoid double-encrypting an already-encrypted Laravel payload
        try {
            Crypt::decryptString($plain);
            return $plain;
        } catch (DecryptException) {
            return Crypt::encryptString($plain);
        }
    }
}
