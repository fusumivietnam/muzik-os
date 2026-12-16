<?php

namespace App\Services\Catalog;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

class CorrectionContext
{
    /** @param array<string, mixed> $context */
    public static function issue(array $context, string $session): string
    {
        return Crypt::encryptString(json_encode([
            'context' => $context,
            'session' => hash('sha256', $session),
            'issued_at' => now()->getTimestamp(),
        ], JSON_THROW_ON_ERROR));
    }

    /** @param array<string, mixed> $context */
    public static function check(mixed $token, array $context, string $session): void
    {
        if (! is_string($token) || strlen($token) > 4096) {
            throw new CatalogConflict('Refresh the correction context.');
        }
        try {
            $data = json_decode(Crypt::decryptString($token), true);
        } catch (DecryptException) {
            throw new CatalogConflict('Refresh the correction context.');
        }
        $at = now()->getTimestamp();
        if (! is_array($data) || ($data['context'] ?? null) !== $context
            || ($data['session'] ?? null) !== hash('sha256', $session)
            || ! is_int($data['issued_at'] ?? null)
            || $data['issued_at'] > $at || $data['issued_at'] <= $at - 1800) {
            throw new CatalogConflict('Refresh the correction context.');
        }
    }
}
