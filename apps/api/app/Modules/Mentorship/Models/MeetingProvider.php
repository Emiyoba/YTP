<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An allowed meeting provider (H9, L2, D-161). A link is accepted when it is `https` and its host is one of
 * the provider's hosts or a subdomain of one. Switching a provider off stops new links only.
 *
 * @property string $id
 * @property string $name
 * @property list<string> $hosts
 * @property bool $active
 * @property int $position
 */
class MeetingProvider extends Model
{
    use HasUuids;

    protected $fillable = ['name', 'hosts', 'active', 'position'];

    protected function casts(): array
    {
        return ['hosts' => 'array', 'active' => 'boolean', 'position' => 'integer'];
    }

    public function matches(string $host): bool
    {
        $host = strtolower($host);
        foreach ($this->hosts as $allowed) {
            $allowed = strtolower($allowed);
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return true;
            }
        }

        return false;
    }
}
