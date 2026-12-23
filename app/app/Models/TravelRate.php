<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 旅費規程の1行（2026-12-23）。役職ごとの日当（1日あたり）と宿泊の上限（1泊あたり）。
 * 金額は会社が決める（このシステムは既定の金額を持たない）。役職が空の行は、役職の行が無い人に当てはまる。
 */
class TravelRate extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['per_diem' => 'integer', 'lodging_limit' => 'integer'];
    }

    /** その人に当てはまる行（役職が同じ行 → 役職が空の行 → 無し） */
    public static function for(?User $u): ?self
    {
        $g = trim((string) ($u?->grade ?? ''));
        return ($g !== '' ? self::where('grade', $g)->orderBy('sort')->first() : null)
            ?? self::where('grade', '')->orderBy('sort')->first();
    }

    public function label(): string
    {
        return $this->grade !== '' ? $this->grade : 'だれにでも当てはまる行';
    }
}
