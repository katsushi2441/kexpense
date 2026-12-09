<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** 申請の記録（状態の変更・メモ）。直さない・消さない */
class ReportEvent extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array { return ['at' => 'datetime']; }
}
