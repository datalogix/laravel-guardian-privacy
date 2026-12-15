<?php

namespace Datalogix\GuardianPrivacy\Support\Auth;

use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\Guardian\Support\Security\KeyedHash;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The exports made in the queue, kept until they expire, downloaded or not: `guardian:prune` deletes them.
 * Each one lives in a folder named after its user, so a link only opens the file of whoever is logged in.
 */
class DataExportFiles
{
    public const FOLDER = 'guardian/exports';

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(Model $user, array $data): string
    {
        $id = (string) Str::uuid();

        $this->disk()->put(static::FOLDER.'/'.KeyedHash::make($this->owner($user))."/{$id}.json", json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $id;
    }

    public function find(Model $user, string $id): ?string
    {
        if (! Str::isUuid($id)) {
            return null;
        }

        foreach ($this->folders($user) as $folder) {
            if ($this->disk()->exists("{$folder}/{$id}.json")) {
                return "{$folder}/{$id}.json";
            }
        }

        return null;
    }

    public function disk(): Filesystem
    {
        return Storage::disk(config('guardian-privacy.data_export.disk'));
    }

    public static function expireHours(): int
    {
        return max(1, (int) (config('guardian-privacy.data_export.expire_hours') ?? 24));
    }

    /**
     * Those older than their hours, or than `$days` (from `guardian:prune --days`).
     */
    public function prune(?int $days = null): int
    {
        $cutoff = ($days === null ? now()->subHours(static::expireHours()) : now()->subDays($days))->getTimestamp();
        $deleted = 0;

        foreach ($this->disk()->allFiles(static::FOLDER) as $file) {
            if ($this->disk()->lastModified($file) < $cutoff) {
                $this->disk()->delete($file);
                $deleted++;
            }
        }

        // A folder per user ever exported: left empty, they would pile up.
        foreach ($this->disk()->directories(static::FOLDER) as $folder) {
            if ($this->disk()->allFiles($folder) === []) {
                $this->disk()->deleteDirectory($folder);
            }
        }

        return $deleted;
    }

    public function forget(Model $user): void
    {
        foreach ($this->folders($user) as $folder) {
            $this->disk()->deleteDirectory($folder);
        }
    }

    /**
     * With the previous application keys too: an export made before the key rotated is still found.
     *
     * @return array<int, string>
     */
    protected function folders(Model $user): array
    {
        return array_map(fn (string $owner): string => static::FOLDER."/{$owner}", KeyedHash::makeAll($this->owner($user)));
    }

    protected function owner(Model $user): string
    {
        return $user->getMorphClass().'|'.UserAttributes::keyOf($user);
    }
}
