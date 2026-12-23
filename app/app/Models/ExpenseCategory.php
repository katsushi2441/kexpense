<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** 費目（勘定科目・税区分・領収書が要るか・交通費か・出張の日当／宿泊か） */
class ExpenseCategory extends Model
{
    public const TRIP_KINDS = ['per_diem' => '出張の日当', 'lodging' => '出張の宿泊'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_transport' => 'boolean', 'need_receipt' => 'boolean', 'active' => 'boolean'];
    }
}
