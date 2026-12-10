<?php

namespace App\Services\Catalog;

use App\Models\Artist;
use App\Models\CatalogRevision;
use App\Models\Recording;
use App\Models\Release;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

class PublicCatalog
{
    private const TYPES = ['artists', 'releases', 'recordings'];

    public function __construct(private PublicationService $publication) {}

    /** @return array<string, mixed>|null */
    public function detail(string $type, int $id): ?array
    {
        return CatalogTransaction::run(function () use ($type, $id) {
            $row = $this->read($type, $id);
            if ($row === null) {
                return null;
            }
            foreach (['billing', 'credits'] as $section) {
                foreach ($row[$section] as &$entry) {
                    $artist = $this->read('artists', $entry['artist_id']);
                    if ($artist === null) {
                        return null;
                    }
                    $entry['name'] = $artist['fields']['display_name'];
                }
                unset($entry);
            }
            foreach ($row['tracks'] as &$track) {
                $recording = $this->read('recordings', $track['recording_id']);
                if ($recording === null) {
                    return null;
                }
                $track['name'] = $recording['fields']['title'];
            }
            unset($track);
            $row['related'] = $this->related($type, $id);

            return $row;
        });
    }

    /** @return array<string, mixed>|null */
    public function listening(string $type, int $id): ?array
    {
        if (! in_array($type, ['recordings', 'releases'], true)) {
            return null;
        }

        return CatalogTransaction::run(function () use ($type, $id) {
            $entity = $type === 'recordings'
                ? Recording::query()->find($id)
                : Release::query()->find($id);
            if ($entity === null || ($projection = $this->publication->publicProjection($entity)) === null) {
                return null;
            }
            $payload = $projection['payload'];
            $artists = [];
            foreach (array_slice($payload['billing'] ?? [], 0, 8) as $entry) {
                $artist = $this->read('artists', $entry['artist_id']);
                if ($artist === null) {
                    return null;
                }
                $artists[] = ['id' => $artist['id'], 'name' => $artist['fields']['display_name']];
            }
            $links = array_map(
                fn (array $link) => ['provider' => $link['provider'], 'url' => $link['url']],
                $payload['fields']['listening_links'] ?? [],
            );

            return [
                'id' => $id,
                'title' => $payload['fields']['title'],
                'artists' => $artists,
                'releases' => $type === 'recordings' ? $this->related($type, $id) : [],
                'links' => $links,
            ];
        });
    }

    /** @return list<array<string, mixed>> */
    private function related(string $type, int $id): array
    {
        $kinds = match ($type) {
            'artists' => ['releases', 'recordings'],
            'recordings' => ['releases'],
            default => [],
        };
        $items = [];
        $examined = 0;
        foreach ($kinds as $kind) {
            $column = $kind === 'releases' ? 'release_id' : 'recording_id';
            $query = CatalogRevision::query()->whereNotNull($column)
                ->whereRaw('(select action from catalog_revision_events where revision_id = catalog_revisions.id order by sequence desc limit 1) = ?', ['published']);
            if ($type === 'artists') {
                $query->where(function ($query) use ($id) {
                    $match = json_encode([['artist_id' => $id]], JSON_THROW_ON_ERROR);
                    $query->whereRaw("payload->'billing' @> cast(? as jsonb)", [$match])
                        ->orWhereRaw("payload->'credits' @> cast(? as jsonb)", [$match]);
                });
            } else {
                $query->whereRaw("payload->'tracks' @> cast(? as jsonb)", [json_encode([['recording_id' => $id]], JSON_THROW_ON_ERROR)]);
            }
            foreach ($query->select($column)->distinct()->orderBy($column)->limit(100 - $examined)->pluck($column) as $candidate) {
                $examined++;
                $row = $this->read($kind, (int) $candidate);
                if ($row === null) {
                    continue;
                }
                $matches = $type === 'artists'
                    ? in_array($id, array_column($row['billing'], 'artist_id'), true) || in_array($id, array_column($row['credits'], 'artist_id'), true)
                    : in_array($id, array_column($row['tracks'], 'recording_id'), true);
                if (! $matches) {
                    continue;
                }
                $items[] = ['type' => $kind, 'id' => $row['id'], 'name' => $row['fields']['title']];
                if (count($items) === 20 || $examined === 100) {
                    return $items;
                }
            }
        }

        return $items;
    }

    /** @return array<string, mixed>|null */
    private function read(string $type, int $id): ?array
    {
        $entity = match ($type) {
            'artists' => Artist::query()->find($id),
            'releases' => Release::query()->find($id),
            'recordings' => Recording::query()->find($id),
            default => null,
        };
        if ($entity === null || ($projection = $this->publication->publicProjection($entity)) === null) {
            return null;
        }
        $payload = $projection['payload'];
        $fields = match ($type) {
            'artists' => ['display_name', 'kind'],
            'releases' => ['title', 'release_type', 'release_date'],
            default => ['title', 'duration_ms'],
        };

        return [
            'type' => $type,
            'id' => $id,
            'fields' => array_intersect_key($payload['fields'], array_flip($fields)),
            'aliases' => array_map(fn (array $row) => ['name' => $row['name']], $payload['aliases'] ?? []),
            'billing' => array_map(fn (array $row) => ['artist_id' => $row['artist_id'], 'position' => $row['position']], $payload['billing'] ?? []),
            'tracks' => array_map(fn (array $row) => ['recording_id' => $row['recording_id'], 'medium_no' => $row['medium_no'], 'position' => $row['position'], 'display_title' => $row['display_title']], $payload['tracks'] ?? []),
            'credits' => array_map(fn (array $row) => ['artist_id' => $row['artist_id'], 'role' => $row['role']], $payload['credits']),
            'citations' => $projection['citations'],
        ];
    }

    /** @return array{items: list<array<string, mixed>>, next: string|null} */
    public function browse(?string $type, string $term, ?string $cursor): array
    {
        if ($type !== null && ! in_array($type, self::TYPES, true)) {
            throw ValidationException::withMessages(['type' => 'Invalid entity type.']);
        }
        $types = $type === null ? self::TYPES : [$type];
        $start = 0;
        $after = 0;
        if ($cursor !== null) {
            try {
                $decoded = json_decode(Crypt::decryptString($cursor), true);
            } catch (DecryptException) {
                throw ValidationException::withMessages(['cursor' => 'Invalid continuation.']);
            }
            if (! is_array($decoded) || ($decoded['type'] ?? null) !== $type || ($decoded['term'] ?? null) !== $term
                || ! is_int($decoded['index'] ?? null) || ! isset($types[$decoded['index']])
                || ! is_int($decoded['after'] ?? null) || $decoded['after'] < 0) {
                throw ValidationException::withMessages(['cursor' => 'Invalid continuation.']);
            }
            $start = $decoded['index'];
            $after = $decoded['after'];
        }

        return CatalogTransaction::run(function () use ($types, $type, $term, $start, $after) {
            $items = [];
            $examined = 0;
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
            for ($index = $start; $index < count($types); $index++) {
                $kind = $types[$index];
                $column = match ($kind) {
                    'artists' => 'artist_id',
                    'releases' => 'release_id',
                    'recordings' => 'recording_id',
                };
                $query = CatalogRevision::query()->whereNotNull($column)->where($column, '>', $after)
                    ->whereRaw('(select action from catalog_revision_events where revision_id = catalog_revisions.id order by sequence desc limit 1) = ?', ['published']);
                if ($term !== '') {
                    $query->where(function ($query) use ($pattern, $kind) {
                        $query->whereRaw("payload->'fields'->>? ILIKE ? ESCAPE '!'", [$kind === 'artists' ? 'display_name' : 'title', $pattern]);
                        if ($kind === 'artists') {
                            $query->orWhereRaw("exists (select 1 from jsonb_array_elements(coalesce(payload->'aliases', '[]'::jsonb)) as alias where alias->>'name' ILIKE ? ESCAPE '!')", [$pattern]);
                        }
                    });
                }
                $ids = $query->select($column)->distinct()->orderBy($column)->limit(101 - $examined)->pluck($column);
                foreach ($ids as $id) {
                    if ($examined === 100 || count($items) === 20) {
                        return ['items' => $items, 'next' => Crypt::encryptString(json_encode(['type' => $type, 'term' => $term, 'index' => $index, 'after' => $after], JSON_THROW_ON_ERROR))];
                    }
                    $after = (int) $id;
                    $examined++;
                    $row = $this->read($kind, $after);
                    if ($row !== null) {
                        $items[] = ['type' => $kind, 'id' => $after, 'name' => $row['fields'][$kind === 'artists' ? 'display_name' : 'title']];
                    }
                }
                $after = 0;
            }

            return ['items' => $items, 'next' => null];
        });
    }
}
