<?php

namespace App\Services\Catalog;

use App\Models\Artist;
use App\Models\Recording;
use App\Models\Release;
use DomainException;

class ListeningLinkPolicy
{
    /** @return list<array{provider: string, url: string, provider_target_id: string}> */
    public function normalize(Artist|Release|Recording $entity, mixed $value): array
    {
        if ($entity instanceof Artist || ! is_array($value) || ! array_is_list($value)
            || count($value) < 1 || count($value) > 8) {
            throw new DomainException('Invalid listening link assertion.');
        }
        $links = [];
        $seen = [];
        foreach ($value as $item) {
            if (! is_array($item) || count($item) !== 3
                || ! is_string($item['provider'] ?? null)
                || ! is_string($item['url'] ?? null)
                || ! is_string($item['provider_target_id'] ?? null)) {
                throw new DomainException('Invalid listening link shape.');
            }
            $provider = $item['provider'];
            $url = $item['url'];
            $target = $item['provider_target_id'];
            if (preg_match('/\\A[a-z][a-z0-9_]{0,31}\\z/D', $provider) !== 1
                || preg_match('/\\A[A-Za-z0-9_-]{1,128}\\z/D', $target) !== 1
                || strlen($url) > 512
                || ! $this->allowed($entity, $provider, $target, $url)) {
                throw new DomainException('Unapproved listening destination.');
            }
            $key = $provider.':'.$target;
            if (isset($seen[$key])) {
                throw new DomainException('Duplicate listening destination.');
            }
            $seen[$key] = true;
            $links[] = ['provider' => $provider, 'url' => $url, 'provider_target_id' => $target];
        }
        usort($links, fn (array $a, array $b) => strcmp($a['provider'], $b['provider']) ?: strcmp($a['provider_target_id'], $b['provider_target_id']));
        // PostgreSQL jsonb text adds whitespace after separators; reserve it explicitly.
        $bytes = 2 + max(0, count($links) - 1) * 2;
        foreach ($links as $link) {
            $bytes += strlen(json_encode($link, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)) + 5;
        }
        if ($bytes > 1800) {
            throw new DomainException('Listening assertion exceeds its storage budget.');
        }

        return $links;
    }

    private function isolatedVisualCi(): bool
    {
        return getenv('GITHUB_ACTIONS') === 'true' && getenv('MUZIK_VISUAL_CI') === '1'
            && config('database.default') === 'pgsql'
            && config('database.connections.pgsql.host') === '127.0.0.1'
            && config('database.connections.pgsql.database') === 'muzik_test'
            && config('database.connections.pgsql.username') === 'muzik_ci'
            && config('database.connections.pgsql.url') === null;
    }

    private function allowed(Release|Recording $entity, string $provider, string $target, string $url): bool
    {
        // No production provider is approved. Synthetic policy is isolated to testing.
        if (! app()->environment('testing') || (config('catalog.synthetic_listening') !== true && ! $this->isolatedVisualCi()) || $provider !== 'synthetic') {
            return false;
        }
        $kind = $entity instanceof Release ? 'release' : 'recording';

        return $url === 'https://example.invalid/'.$kind.'/'.$target;
    }
}
