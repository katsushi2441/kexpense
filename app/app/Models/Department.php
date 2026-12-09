<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** 部署。承認する人（manager）を1人持つ */
class Department extends Model
{
    protected $guarded = [];

    public function manager(): BelongsTo { return $this->belongsTo(User::class, 'manager_id'); }

    public function users(): HasMany { return $this->hasMany(User::class); }
}
