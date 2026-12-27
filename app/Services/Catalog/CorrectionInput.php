<?php

namespace App\Services\Catalog;

use Illuminate\Validation\ValidationException;

class CorrectionInput
{
    /** @return list<string> */
    public static function categories(string $type): array
    {
        return match ($type) {
            'artists' => ['display_name', 'kind', 'alias_context', 'other_context'],
            'releases' => ['title', 'release_type', 'release_date', 'billing_context', 'track_context', 'credit_context', 'listening_context', 'other_context'],
            'recordings' => ['title', 'duration_ms', 'billing_context', 'credit_context', 'listening_context', 'other_context'],
            default => [],
        };
    }

    /** @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public static function fields(string $type, array $payload): array
    {
        $keys = match ($type) {
            'artists' => ['display_name', 'kind'],
            'releases' => ['title', 'release_type', 'release_date'],
            'recordings' => ['title', 'duration_ms'],
            default => [],
        };

        return array_intersect_key($payload['fields'] ?? [], array_flip($keys));
    }

    private static function require(bool $condition, string $field): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([$field => 'Invalid correction input.']);
        }
    }

    public static function text(mixed $value, string $field, int $limit, bool $multiline = true): string
    {
        self::require(is_string($value), $field);
        if (! is_string($value)) {
            throw ValidationException::withMessages([$field => 'Text required.']);
        }
        $value = trim($value);
        $controls = $multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u' : '/[\x00-\x1F\x7F]/u';
        self::require(mb_check_encoding($value, 'UTF-8') && preg_match($controls, $value) === 0 && mb_strlen($value) <= $limit && preg_match('/\S/u', $value) === 1, $field);

        return $value;
    }

    /** @param array<string, mixed> $input
     * @return array{category: string, proposed_value: mixed, explanation: string, evidence_reference: string|null}
     */
    public static function proposal(string $type, array $input): array
    {
        self::require(array_diff(array_keys($input), ['context', 'category', 'proposed_value', 'explanation', 'evidence_reference']) === [], 'category');
        $category = $input['category'] ?? null;
        if (! is_string($category) || ! in_array($category, self::categories($type), true)) {
            throw ValidationException::withMessages(['category' => 'Invalid correction category.']);
        }
        $value = $input['proposed_value'] ?? null;
        if (str_ends_with($category, '_context')) {
            self::require($value === null, 'proposed_value');
        } elseif ($category === 'duration_ms') {
            self::require(is_int($value) && $value >= 1 && $value <= 2147483647, 'proposed_value');
        } elseif ($category === 'release_date') {
            if (! is_array($value) || array_diff(array_keys($value), ['year', 'month', 'day']) !== [] || ! is_int($value['year'] ?? null)) {
                throw ValidationException::withMessages(['proposed_value' => 'Invalid release date.']);
            }
            $year = $value['year'];
            $month = $value['month'] ?? null;
            $day = $value['day'] ?? null;
            self::require($year >= 1 && $year <= 9999, 'proposed_value');
            self::require(! array_key_exists('month', $value) || (is_int($month) && $month >= 1 && $month <= 12), 'proposed_value');
            self::require(! array_key_exists('day', $value) || (is_int($month) && is_int($day) && checkdate($month, $day, $year)), 'proposed_value');
            $value = ['year' => $year] + ($month === null ? [] : ['month' => $month]) + ($day === null ? [] : ['day' => $day]);
        } else {
            $value = self::text($value, 'proposed_value', in_array($category, ['kind', 'release_type'], true) ? 32 : 255, false);
        }

        return [
            'category' => $category,
            'proposed_value' => $value,
            'explanation' => self::text($input['explanation'] ?? null, 'explanation', 2000),
            'evidence_reference' => ($input['evidence_reference'] ?? null) === null ? null : self::text($input['evidence_reference'], 'evidence_reference', 1000),
        ];
    }
}
