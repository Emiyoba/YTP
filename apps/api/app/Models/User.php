<?php

namespace App\Models;

use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Notifications\ResetPasswordNotification;
use App\Modules\Identity\Notifications\VerifyEmailNotification;
use App\Modules\Talent\Models\TalentProfile;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Laravel\Sanctum\HasApiTokens;

/**
 * A YTP account. One person, one account, any number of roles (D-021).
 * Stays in App\Models (Laravel's auth convention); identity logic lives in
 * App\Modules\Identity.
 *
 * @property string $id
 * @property string $first_name
 * @property string $last_name
 * @property string $email
 * @property string $status
 * @property ?string $active_workspace
 * @property ?Carbon $email_verified_at
 * @property ?Carbon $suspended_at
 * @property ?Carbon $last_login_at
 * @property string $time_zone
 * @property ?Carbon $mentorship_adult_declared_at
 */
#[Fillable(['first_name', 'last_name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuids, Notifiable;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    protected $attributes = ['status' => self::STATUS_ACTIVE];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'suspended_at' => 'datetime',
            'last_login_at' => 'datetime',
            'mentorship_adult_declared_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** Emails are always stored trimmed and lower-case. */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $value) => mb_strtolower(trim($value)));
    }

    protected function fullName(): Attribute
    {
        return Attribute::make(get: fn () => trim("{$this->first_name} {$this->last_name}"));
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification);
    }

    /** @param  string  $token */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /** @return HasOne<TalentProfile, $this> */
    public function talentProfile(): HasOne
    {
        return $this->hasOne(TalentProfile::class);
    }

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)->withPivot(['assigned_by', 'assigned_at']);
    }

    public function isSuspended(): bool
    {
        return $this->status === self::STATUS_SUSPENDED;
    }

    public function hasRole(string $slug): bool
    {
        return $this->loadedRoles()->contains('slug', $slug);
    }

    public function hasPermission(string $slug): bool
    {
        return $this->permissionSlugs()->contains($slug);
    }

    /** @return Collection<int, string> */
    public function permissionSlugs(): Collection
    {
        return $this->loadedRoles()
            ->flatMap(fn (Role $role) => $role->permissions->pluck('slug'))
            ->unique()
            ->sort()
            ->values();
    }

    /**
     * Workspaces this user may open, in the order defined in config/rbac.php.
     *
     * @return Collection<int, string>
     */
    public function workspaces(): Collection
    {
        $order = array_keys(config('rbac.workspaces'));
        $mine = $this->loadedRoles()
            ->pluck('workspace')
            ->filter(fn (string $w) => $this->hasPermission("workspace.{$w}.access"))
            ->unique();

        return collect($order)->filter(fn (string $w) => $mine->contains($w))->values();
    }

    public function canAccessWorkspace(string $workspace): bool
    {
        return $this->workspaces()->contains($workspace);
    }

    /** The stored workspace if still authorised, otherwise the first authorised one. */
    public function currentWorkspace(): ?string
    {
        $workspaces = $this->workspaces();

        return $workspaces->contains($this->active_workspace)
            ? $this->active_workspace
            : $workspaces->first();
    }

    /** Highest role rank held (0 when the user has no roles). */
    public function highestRank(): int
    {
        return (int) $this->loadedRoles()->max('rank');
    }

    /** @return Collection<int, Role> */
    private function loadedRoles(): Collection
    {
        $this->loadMissing('roles.permissions');

        return $this->roles;
    }
}
