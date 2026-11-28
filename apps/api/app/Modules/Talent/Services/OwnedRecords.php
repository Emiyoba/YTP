<?php

namespace App\Modules\Talent\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Owner-scoped, ordered records (education, certifications; later stages
 * reuse it). Every query is restricted to the signed-in user, so another
 * user's id is simply "not found" (404). Audit entries carry field names and
 * record ids only (D-027).
 */
class OwnedRecords
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $model
     * @return Collection<int, T>
     */
    public function list(User $user, string $model): Collection
    {
        return $model::where('user_id', $user->id)->orderBy('position')->orderBy('created_at')->get();
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $model
     * @return T
     */
    public function findOwned(User $user, string $model, string $id): Model
    {
        return $model::where('user_id', $user->id)->whereKey($id)->firstOrFail();
    }

    /**
     * @param  class-string<Model>  $model
     * @param  array<string, mixed>  $attributes
     */
    public function create(User $user, string $model, array $attributes, int $max, string $event): Model
    {
        return DB::transaction(function () use ($user, $model, $attributes, $max, $event) {
            // Serialise concurrent creates for this user (limit and position).
            User::whereKey($user->id)->lockForUpdate()->first();
            $count = $model::where('user_id', $user->id)->count();
            if ($count >= $max) {
                throw ValidationException::withMessages(['limit' => "You can add up to {$max} records here."]);
            }

            $record = new $model($attributes);
            $record->forceFill(['user_id' => $user->id, 'position' => $count])->save();
            $this->audit->record("talent.{$event}_added", $user, $record, metadata: ['record_id' => $record->getKey()]);

            return $record;
        });
    }

    /** @param  array<string, mixed>  $attributes */
    public function update(User $user, Model $record, array $attributes, string $event): Model
    {
        $record->fill($attributes);
        $changed = array_keys($record->getDirty());
        if ($changed !== []) {
            $record->save();
            $this->audit->record("talent.{$event}_updated", $user, $record, metadata: ['record_id' => $record->getKey(), 'fields' => $changed]);
        }

        return $record;
    }

    /** @param  class-string<Model>  $model */
    public function delete(User $user, string $model, Model $record, string $event): void
    {
        DB::transaction(function () use ($user, $model, $record, $event) {
            $id = $record->getKey();
            $record->delete();
            $this->renumber($user, $model);
            $this->audit->record("talent.{$event}_deleted", $user, null, metadata: ['record_id' => $id]);
        });
    }

    /**
     * Reorder with the exact set of the user's record ids (no more, no fewer).
     *
     * @param  class-string<Model>  $model
     * @param  list<string>  $ids
     */
    public function reorder(User $user, string $model, array $ids, string $event): void
    {
        DB::transaction(function () use ($user, $model, $ids, $event) {
            $owned = $model::where('user_id', $user->id)->lockForUpdate()->pluck('id')->map(fn ($id) => (string) $id)->all();

            $given = array_map('strval', $ids);
            if (count($given) !== count(array_unique($given)) || count($given) !== count($owned) || array_diff($given, $owned) !== []) {
                throw ValidationException::withMessages(['ids' => 'Send every one of your records exactly once, in the new order.']);
            }

            foreach ($given as $position => $id) {
                $model::whereKey($id)->update(['position' => $position]);
            }
            $this->audit->record("talent.{$event}_reordered", $user, null, metadata: ['count' => count($given)]);
        });
    }

    /** @param  class-string<Model>  $model */
    private function renumber(User $user, string $model): void
    {
        foreach ($model::where('user_id', $user->id)->orderBy('position')->orderBy('created_at')->pluck('id')->values() as $position => $id) {
            $model::whereKey($id)->update(['position' => $position]);
        }
    }
}
