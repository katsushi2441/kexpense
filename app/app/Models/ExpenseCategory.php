<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** 費目（勘定科目・税区分・領収書が要るか・交通費か） */
class ExpenseCategory extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_transport' => 'boolean', 'need_receipt' => 'boolean', 'active' => 'boolean'];
    }
}
