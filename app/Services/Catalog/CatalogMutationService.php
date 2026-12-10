<?php

namespace App\Services\Catalog;

use App\Models\Artist;
use App\Models\ArtistAlias;
use App\Models\CatalogMutationEvent;
use App\Models\Credit;
use App\Models\Evidence;
use App\Models\MetadataClaim;
use App\Models\Recording;
use App\Models\RelationshipClaim;
use App\Models\Release;
use App\Models\Source;
use App\Models\Track;
use App\Models\User;
use Closure;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CatalogMutationService
{
    /** @return array<string, int|null> */
    public function target(Artist|Release|Recording $entity): array
    {
        return [
            'artist_id' => $entity instanceof Artist ? $entity->id : null,
            'release_id' => $entity instanceof Release ? $entity->id : null,
            'recording_id' => $entity instanceof Recording ? $entity->id : null,
        ];
    }

    public function find(string $type, int $id, bool $lock = false): Artist|Release|Recording
    {
        return match ($type) {
            'artists' => Artist::query()->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id),
            'releases' => Release::query()->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id),
            'recordings' => Recording::query()->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id),
            default => throw ValidationException::withMessages(['type' => 'Unknown catalog type.']),
        };
    }

    public function type(Artist|Release|Recording $entity): string
    {
        return match (true) {
            $entity instanceof Artist => 'artists',
            $entity instanceof Release => 'releases',
            default => 'recordings',
        };
    }

    public function sequence(Artist|Release|Recording $entity): int
    {
        return (int) CatalogMutationEvent::query()->where($this->target($entity))->max('sequence');
    }

    private function actor(User $user): User
    {
        $actor = User::query()->lockForUpdate()->findOrFail($user->id);
        Gate::forUser($actor)->authorize('catalog.edit');

        return $actor;
    }

    private function rule(bool $condition, string $field, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    private function reason(string $reason): string
    {
        $this->rule(trim($reason) !== '' && mb_strlen($reason) <= 4000, 'reason', 'A reason is required (maximum 4000 characters).');

        return $reason;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function metadata(string $type, array $input): array
    {
        $rules = match ($type) {
            'artists' => ['display_name' => 'required|string|max:255', 'kind' => 'nullable|string|max:32'],
            'releases' => ['title' => 'required|string|max:255', 'release_type' => 'nullable|string|max:32', 'release_year' => 'nullable|integer|min:1|max:9999', 'release_month' => 'nullable|integer|min:1|max:12', 'release_day' => 'nullable|integer|min:1|max:31'],
            'recordings' => ['title' => 'required|string|max:255', 'duration_ms' => 'nullable|integer|min:1|max:2147483647'],
            default => throw ValidationException::withMessages(['type' => 'Unknown catalog type.']),
        };
        $this->rule(array_diff(array_keys($input), array_keys($rules)) === [], 'metadata', 'Unknown metadata field.');
        $values = Validator::make($input, $rules)->validate();
        foreach ($values as $field => $value) {
            if (is_string($value)) {
                $this->rule(trim($value) !== '', $field, 'Blank values are not allowed.');
            }
        }
        if ($type === 'releases') {
            $year = $values['release_year'] ?? null;
            $month = $values['release_month'] ?? null;
            $day = $values['release_day'] ?? null;
            $this->rule($month === null || $year !== null, 'release_month', 'A year is required.');
            $this->rule($day === null || ($year !== null && $month !== null && checkdate((int) $month, (int) $day, (int) $year)), 'release_day', 'Invalid calendar date.');
        }

        return $values;
    }

    /** @return array<string, mixed> */
    public function snapshot(Artist|Release|Recording $entity): array
    {
        $data = ['metadata' => $entity->only($entity->getFillable())];
        if ($entity instanceof Artist) {
            $data['aliases'] = $entity->aliases()->orderBy('id')->get(['id', 'name'])->toArray();
        } else {
            $table = $entity instanceof Release ? 'artist_release' : 'artist_recording';
            $key = $entity instanceof Release ? 'release_id' : 'recording_id';
            $data['billing'] = DB::table($table)->where($key, $entity->id)->orderBy('position')->get(['artist_id', 'position'])->map(fn ($row) => (array) $row)->all();
            if ($entity instanceof Release) {
                $data['tracks'] = $entity->tracks()->get(['id', 'recording_id', 'medium_no', 'position', 'display_title'])->toArray();
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function audit(User $actor, Artist|Release|Recording $entity, int $sequence, string $action, string $reason, array $before, array $after): void
    {
        CatalogMutationEvent::query()->create($this->target($entity) + [
            'sequence' => $sequence,
            'actor_id' => $actor->id,
            'action' => $action,
            'reason' => $this->reason($reason),
            'before_snapshot' => $before === [] ? (object) [] : $before,
            'after_snapshot' => $after,
            'occurred_at' => now(),
        ]);
    }

    /** @param  array<string, mixed>  $input */
    public function create(User $user, string $type, array $input, string $reason): Artist|Release|Recording
    {
        return CatalogTransaction::run(function () use ($user, $type, $input, $reason) {
            $actor = $this->actor($user);
            $values = $this->metadata($type, $input);
            $entity = match ($type) {
                'artists' => Artist::query()->create($values),
                'releases' => Release::query()->create($values),
                'recordings' => Recording::query()->create($values),
                default => throw ValidationException::withMessages(['type' => 'Unknown catalog type.']),
            };
            $this->audit($actor, $entity, 1, 'create', $reason, [], $this->snapshot($entity));

            return $entity;
        });
    }

    /**
     * @template T
     *
     * @param  Closure(Artist|Release|Recording): T  $operation
     * @return T
     */
    private function mutate(User $user, Artist|Release|Recording $entity, int $expected, string $action, string $reason, Closure $operation): mixed
    {
        return CatalogTransaction::run(function () use ($user, $entity, $expected, $action, $reason, $operation) {
            $actor = $this->actor($user);
            $fresh = $this->find($this->type($entity), $entity->id, true);
            if ($this->sequence($fresh) !== $expected) {
                throw new CatalogConflict('Catalog changed. Refresh and compare before saving.');
            }
            $this->reason($reason);
            $before = $this->snapshot($fresh);
            $result = $operation($fresh);
            $after = $this->snapshot($fresh->refresh());
            if ($result instanceof MetadataClaim || $result instanceof RelationshipClaim || $result instanceof Credit || $result instanceof Evidence) {
                $after['added'] = $result->only($result->getFillable()) + ['id' => $result->id];
            }
            $this->audit($actor, $fresh, $expected + 1, $action, $reason, $before, $after);

            return $result;
        });
    }

    /** @param  array<string, mixed>  $input */
    public function update(User $user, Artist|Release|Recording $entity, int $expected, array $input, string $reason): void
    {
        $this->mutate($user, $entity, $expected, 'update', $reason, function ($fresh) use ($input) {
            $fresh->update($this->metadata($this->type($fresh), array_replace($fresh->only($fresh->getFillable()), $input)));
        });
    }

    public function addAlias(User $user, Artist $artist, int $expected, string $name, string $reason): ArtistAlias
    {
        return $this->mutate($user, $artist, $expected, 'alias_add', $reason, function ($fresh) use ($name) {
            if (! ($fresh instanceof Artist)) {
                throw ValidationException::withMessages(['artist' => 'Artist required.']);
            }
            $this->rule(trim($name) !== '' && mb_strlen($name) <= 255, 'name', 'Invalid alias.');

            return $fresh->aliases()->create(['name' => $name]);
        });
    }

    public function addBilling(User $user, Release|Recording $entity, int $expected, int $artistId, int $position, string $reason): void
    {
        $this->mutate($user, $entity, $expected, 'billing_add', $reason, function ($fresh) use ($artistId, $position) {
            if ($fresh instanceof Artist) {
                throw ValidationException::withMessages(['billing' => 'Release or recording required.']);
            }
            $this->rule($position > 0 && $position <= 2147483647, 'position', 'Invalid position.');
            Artist::query()->findOrFail($artistId);
            $fresh->artists()->attach($artistId, ['position' => $position]);
        });
    }

    /** @param  list<array{id: int, position: int}>  $rows */
    public function reorderBilling(User $user, Release|Recording $entity, int $expected, array $rows, string $reason): void
    {
        $this->mutate($user, $entity, $expected, 'billing_reorder', $reason, function ($fresh) use ($rows) {
            if ($fresh instanceof Artist) {
                throw ValidationException::withMessages(['billing' => 'Release or recording required.']);
            }
            $table = $fresh instanceof Release ? 'artist_release' : 'artist_recording';
            $key = $fresh instanceof Release ? 'release_id' : 'recording_id';
            $current = DB::table($table)->where($key, $fresh->id)->get(['artist_id', 'position']);
            $ids = $current->pluck('artist_id')->map(fn ($id) => (int) $id)->all();
            $this->completeOrder(array_values($ids), $rows);
            $positions = array_column($rows, 'position');
            $this->rule(count(array_unique($positions)) === count($positions), 'rows', 'Duplicate billing position.');
            $offset = max(0, ...$positions, ...$current->pluck('position')->all());
            $this->rule($offset <= 2147483647 - count($rows), 'rows', 'No safe temporary position range.');
            foreach ($rows as $index => $row) {
                DB::table($table)->where($key, $fresh->id)->where('artist_id', $row['id'])->update(['position' => $offset + $index + 1]);
            }
            foreach ($rows as $row) {
                DB::table($table)->where($key, $fresh->id)->where('artist_id', $row['id'])->update(['position' => $row['position'], 'updated_at' => now()]);
            }
        });
    }

    /**
     * @param  array<int, int>  $ids
     * @param  list<array{id: int, position: int, medium_no?: int}>  $rows
     */
    private function completeOrder(array $ids, array $rows): void
    {
        $submitted = array_column($rows, 'id');
        sort($ids);
        sort($submitted);
        $this->rule($ids === $submitted && count($rows) <= 500, 'rows', 'Submit every existing row exactly once.');
        foreach ($rows as $row) {
            $this->rule($row['position'] > 0 && $row['position'] <= 2147483647, 'rows', 'Invalid position.');
        }
    }

    public function saveTrack(User $user, Release $release, int $expected, ?int $trackId, int $recordingId, int $medium, int $position, ?string $title, string $reason): Track
    {
        return $this->mutate($user, $release, $expected, $trackId === null ? 'track_add' : 'track_update', $reason, function ($fresh) use ($trackId, $recordingId, $medium, $position, $title) {
            if (! ($fresh instanceof Release)) {
                throw ValidationException::withMessages(['release' => 'Release required.']);
            }
            $this->rule($medium > 0 && $medium <= 2147483647 && $position > 0 && $position <= 2147483647, 'position', 'Invalid placement.');
            $this->rule($title === null || (trim($title) !== '' && mb_strlen($title) <= 255), 'display_title', 'Invalid display title.');
            Recording::query()->findOrFail($recordingId);
            $values = ['recording_id' => $recordingId, 'medium_no' => $medium, 'position' => $position, 'display_title' => $title];
            if ($trackId === null) {
                return $fresh->tracks()->create($values);
            }
            $track = $fresh->tracks()->findOrFail($trackId);
            $track->update($values);

            return $track;
        });
    }

    /** @param  list<array{id: int, position: int, medium_no: int}>  $rows */
    public function reorderTracks(User $user, Release $release, int $expected, array $rows, string $reason): void
    {
        $this->mutate($user, $release, $expected, 'track_reorder', $reason, function ($fresh) use ($rows) {
            if (! ($fresh instanceof Release)) {
                throw ValidationException::withMessages(['release' => 'Release required.']);
            }
            $tracks = $fresh->tracks()->get();
            $this->completeOrder($tracks->map(fn (Track $track) => $track->id)->values()->all(), $rows);
            $slots = [];
            foreach ($rows as $row) {
                $this->rule($row['medium_no'] > 0 && $row['medium_no'] <= 2147483647, 'rows', 'Invalid medium.');
                $slots[] = $row['medium_no'].':'.$row['position'];
            }
            $this->rule(count(array_unique($slots)) === count($slots), 'rows', 'Duplicate track position.');
            $offset = max(0, ...array_column($rows, 'position'), ...$tracks->pluck('position')->all());
            $this->rule($offset <= 2147483647 - count($rows), 'rows', 'No safe temporary position range.');
            foreach ($rows as $index => $row) {
                Track::query()->where('release_id', $fresh->id)->whereKey($row['id'])->update(['position' => $offset + $index + 1]);
            }
            foreach ($rows as $row) {
                Track::query()->where('release_id', $fresh->id)->whereKey($row['id'])->update(['position' => $row['position'], 'medium_no' => $row['medium_no']]);
            }
        });
    }

    public function addMetadataClaim(User $user, Artist|Release|Recording $entity, int $expected, string $field, mixed $value, string $reason): MetadataClaim
    {
        return $this->mutate($user, $entity, $expected, 'claim_add', $reason, function ($fresh) use ($field, $value) {
            $fields = match (true) {
                $fresh instanceof Artist => ['display_name', 'kind'],
                $fresh instanceof Release => ['title', 'release_type', 'release_date', 'listening_links'],
                default => ['title', 'duration_ms', 'listening_links'],
            };
            $this->rule(in_array($field, $fields, true), 'field', 'Invalid assertion field.');
            if ($field === 'listening_links') {
                try {
                    $value = app(ListeningLinkPolicy::class)->normalize($fresh, $value);
                } catch (DomainException $error) {
                    throw ValidationException::withMessages(['value' => $error->getMessage()]);
                }
            } elseif ($field === 'release_date') {
                $this->rule(is_array($value) && array_diff(array_keys($value), ['year', 'month', 'day']) === [] && isset($value['year']), 'value', 'Invalid date assertion.');
                $date = $this->metadata('releases', ['title' => 'Validation', 'release_year' => $value['year'], 'release_month' => $value['month'] ?? null, 'release_day' => $value['day'] ?? null]);
                $value = ['year' => (int) $date['release_year']];
                if ($date['release_month'] !== null) {
                    $value['month'] = (int) $date['release_month'];
                }
                if ($date['release_day'] !== null) {
                    $value['day'] = (int) $date['release_day'];
                }
            } elseif ($field === 'duration_ms') {
                $this->rule(is_int($value) && $value > 0 && $value <= 2147483647, 'value', 'Invalid duration.');
            } else {
                $this->rule(is_string($value) && trim($value) !== '' && mb_strlen($value) <= (in_array($field, ['kind', 'release_type'], true) ? 32 : 255), 'value', 'Invalid assertion value.');
            }

            return $fresh->metadataClaims()->create(['field' => $field, 'asserted_value' => $value]);
        });
    }

    public function addCredit(User $user, Release|Recording $entity, int $expected, int $artistId, int $roleId, string $reason): Credit
    {
        return $this->mutate($user, $entity, $expected, 'credit_add', $reason, function ($fresh) use ($artistId, $roleId) {
            if ($fresh instanceof Artist) {
                throw ValidationException::withMessages(['credit' => 'Release or recording required.']);
            }

            return $fresh->credits()->create(['artist_id' => $artistId, 'credit_role_id' => $roleId]);
        });
    }

    /** @param  array<string, mixed>  $values */
    public function addRelationshipClaim(User $user, Artist|Release|Recording $entity, int $expected, array $values, string $reason): RelationshipClaim
    {
        return $this->mutate($user, $entity, $expected, 'claim_add', $reason, function ($fresh) use ($values) {
            $kind = $values['kind'] ?? null;
            $allowed = match ($kind) {
                'alias' => ['kind', 'artist_alias_id', 'asserted_alias'],
                'release_billing', 'recording_billing' => ['kind', 'billed_artist_id', 'asserted_position'],
                'track_placement' => ['kind', 'track_id', 'asserted_recording_id', 'asserted_medium_no', 'asserted_position', 'asserted_display_title'],
                default => throw ValidationException::withMessages(['kind' => 'Unknown relationship kind.']),
            };
            $this->rule(array_diff(array_keys($values), $allowed) === [], 'claim', 'Unknown assertion field.');
            if ($kind === 'alias') {
                $this->rule($fresh instanceof Artist && $fresh->aliases()->whereKey($values['artist_alias_id'] ?? 0)->exists(), 'claim', 'Alias does not belong to artist.');
            } elseif ($kind === 'release_billing' || $kind === 'recording_billing') {
                $this->rule(($kind === 'release_billing' && $fresh instanceof Release) || ($kind === 'recording_billing' && $fresh instanceof Recording), 'claim', 'Wrong billing target.');
                $values[$kind === 'release_billing' ? 'release_id' : 'recording_id'] = $fresh->id;
            } else {
                $this->rule($fresh instanceof Release && $fresh->tracks()->whereKey($values['track_id'] ?? 0)->exists(), 'claim', 'Track does not belong to release.');
                $values['release_id'] = $fresh->id;
            }

            return RelationshipClaim::query()->create($values);
        });
    }

    public function claimOwner(Credit|MetadataClaim|RelationshipClaim $claim): Artist|Release|Recording
    {
        if ($claim instanceof RelationshipClaim && $claim->artist_alias_id !== null) {
            return $claim->artistAlias()->firstOrFail()->artist()->firstOrFail();
        }
        if ($claim->release_id !== null) {
            return Release::query()->findOrFail($claim->release_id);
        }
        if ($claim->recording_id !== null) {
            return Recording::query()->findOrFail($claim->recording_id);
        }
        if ($claim instanceof MetadataClaim && $claim->artist_id !== null) {
            return Artist::query()->findOrFail($claim->artist_id);
        }

        throw ValidationException::withMessages(['claim' => 'Unknown claim owner.']);
    }

    public function addEvidence(User $user, Artist|Release|Recording $entity, int $expected, Credit|MetadataClaim|RelationshipClaim $claim, Source $source, string $locator, string $stance, string $reason): Evidence
    {
        return $this->mutate($user, $entity, $expected, 'evidence_add', $reason, function ($fresh) use ($claim, $source, $locator, $stance) {
            $owner = $this->claimOwner($claim);
            $this->rule($this->target($fresh) === $this->target($owner), 'claim', 'Unrelated claim.');
            $this->rule(trim($locator) !== '' && mb_strlen($locator) <= 512, 'locator', 'Invalid locator.');
            $this->rule(in_array($stance, ['supports', 'disputes', 'mentions'], true), 'stance', 'Invalid stance.');
            Source::query()->lockForUpdate()->findOrFail($source->id);

            return $claim->evidence()->create(['source_id' => $source->id, 'locator' => $locator, 'stance' => $stance]);
        });
    }
}
