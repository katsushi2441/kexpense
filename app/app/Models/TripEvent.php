<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** 出張の申請の記録（状態の変更・仮払い・精算・メモ）。直さない・消さない */
class TripEvent extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array { return ['at' => 'datetime']; }
}
