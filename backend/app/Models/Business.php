<?php

namespace App\Models;

use App\Enums\BusinessStatus;
use Database\Factories\BusinessFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A business registered on the platform (central database).
 *
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property string $acronym
 * @property string $domain
 * @property string|null $database
 * @property BusinessStatus $status
 * @property string $owner_email
 * @property string|null $provisioning_error
 */
class Business extends Model
{
    /** @use HasFactory<BusinessFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /** Central model: always lives in bf_central, never in a tenant database. */
    protected $connection = 'central';

    /** `database` and `status` are deliberately NOT fillable (TEN-11, TEN-12). */
    protected $fillable = ['name', 'acronym', 'domain', 'owner_email'];

    protected $attributes = ['status' => 'provisioning'];

    /** Generate a UUID for the `uuid` column; `id` stays a normal auto-increment key. */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    protected function casts(): array
    {
        return ['status' => BusinessStatus::class];
    }

    public function isActive(): bool
    {
        return $this->status->acceptsRequests();
    }
}
