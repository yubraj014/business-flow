<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobTitle extends Model
{
    protected $connection = 'tenant';

    protected $fillable = ['name', 'description', 'is_driver'];

    protected function casts(): array
    {
        return ['is_driver' => 'boolean'];
    }

    /** @return HasMany<Staff, $this> */
    public function staff(): HasMany
    {
        return $this->hasMany(Staff::class);
    }
}
