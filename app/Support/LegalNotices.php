<?php

namespace App\Support;

class LegalNotices
{
    private const LABELS = [
        'privacy' => 'Privacy',
        'terms' => 'Terms',
        'rights' => 'Rights',
    ];

    /**
     * @return array{title: string, version: string, effectiveDate: string, paragraphs: list<string>}|null
     */
    public static function notice(string $key): ?array
    {
        if (! isset(self::LABELS[$key])) {
            return null;
        }

        $notice = config('legal.notices.'.$key);
        if (! is_array($notice) || ($notice['approved'] ?? false) !== true) {
            return null;
        }

        $title = $notice['title'] ?? null;
        $version = $notice['version'] ?? null;
        $effectiveDate = $notice['effectiveDate'] ?? null;
        $paragraphs = $notice['paragraphs'] ?? null;
        if (! is_string($title) || trim($title) === '' || ! is_string($version) || trim($version) === ''
            || ! is_string($effectiveDate) || trim($effectiveDate) === ''
            || ! is_array($paragraphs) || ! array_is_list($paragraphs) || $paragraphs === []) {
            return null;
        }

        foreach ($paragraphs as $paragraph) {
            if (! is_string($paragraph) || trim($paragraph) === '') {
                return null;
            }
        }

        return ['title' => $title, 'version' => $version, 'effectiveDate' => $effectiveDate, 'paragraphs' => $paragraphs];
    }

    /**
     * @return list<array{href: string, label: string}>
     */
    public static function links(): array
    {
        $links = [];
        foreach (self::LABELS as $key => $label) {
            if (self::notice($key) !== null) {
                $links[] = ['href' => '/'.$key, 'label' => $label];
            }
        }

        return $links;
    }
}
