<?php

namespace Tests\Feature;

use App\Console\Commands\InitCategories;
use App\Models\Department;
use App\Models\ExpenseCategory;
use App\Models\TravelRate;
use App\Models\Trip;
use App\Models\User;
use App\Services\JournalExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 出張旅費（2026-12-23）: 申請 → 承認 → 仮払い → 精算（日当・宿泊の上限）→ 差額 → 仕訳 */
class TripTest extends TestCase
{
    use RefreshDatabase;

    private User $me; private User $boss; private User $acc;

    protected function setUp(): void
    {
        parent::setUp();
        InitCategories::insert();
        $d = Department::create(['code' => 'S', 'name' => '営業部']);
        $mk = fn ($n, $role, $g) => User::create(['name' => $n, 'email' => $n.'@example.com', 'password' => 'x-password-1', 'role' => $role, 'department_id' => $d->id, 'active' => true, 'grade' => $g]);
        $this->me = $mk('me', 'applicant', '一般');
        $this->boss = $mk('boss', 'approver', '部長');
        $this->acc = $mk('acc', 'accountant', '一般');
        $d->update(['manager_id' => $this->boss->id]);
        TravelRate::create(['grade' => '一般', 'per_diem' => 2000, 'lodging_limit' => 9000]);
    }

    private function trip(array $o = []): Trip
    {
        return Trip::create(array_merge(['user_id' => $this->me->id, 'destination' => '大阪', 'purpose' => '展示会', 'depart_on' => now()->subDays(4)->toDateString(),
            'return_on' => now()->subDays(2)->toDateString(), 'nights' => 2, 'advance_amount' => 50000, 'status' => 'draft'], $o));
    }

    public function test_flow_refund_and_journal(): void
    {
        $t = $this->trip();
        $this->assertSame(3, $t->days());
        $this->assertSame(6000, $t->perDiemTotal());
        $this->assertSame(18000, $t->lodgingLimitTotal());
        $t->submit($this->me);
        $this->assertSame($this->boss->id, $t->approver_id);
        $this->assertFalse($t->canApprove($this->me));
        $t->approve($this->boss);
        $this->assertFalse($t->canSettle($this->boss));
        $t->payAdvance($this->acc, now()->subDays(5)->toDateString());
        $r = $t->settle($this->me);
        $this->assertSame(6000, (int) $r->total);
        $hotel = ExpenseCategory::where('trip_kind', 'lodging')->first();
        $r->items()->create(['used_on' => now()->subDays(3)->toDateString(), 'category_id' => $hotel->id, 'amount' => 20000, 'receipt_path' => null]);
        $r->refresh();
        $this->assertSame(26000, (int) $r->total);
        $this->assertSame(-24000, $r->balance());
        $this->assertSame('返金を受ける 24,000円', $r->balanceLabel());
        $this->assertCount(1, $r->policyNotes());
        $this->assertStringContainsString('2,000円超えています', $r->policyNotes()[0]);
        $this->assertFalse($t->fresh()->canSettle($this->me), '精算は1つの出張に1つ');
        // 領収書が無いので申請は止まる（これまでの決まりは変わらない）
        $this->expectException(\DomainException::class);
        $r->submit($this->me);
    }

    public function test_journal_lines(): void
    {
        $t = $this->trip(['advance_amount' => 10000]);
        $t->submit($this->me); $t->approve($this->boss); $t->payAdvance($this->acc, now()->toDateString());
        $r = $t->settle($this->me);
        $r->forceFill(['status' => 'checked', 'checked_at' => now(), 'checked_by' => $this->acc->id])->save();
        $this->actingAs($this->acc);
        $j = JournalExport::build(now()->subDays(10)->toDateString(), now()->toDateString(), true);
        $csv = mb_convert_encoding($j['csv'], 'UTF-8', 'SJIS-win');
        $this->assertSame(1, $j['advances']);
        $this->assertStringContainsString('"仮払金","me","営業部","対象外",10000,0,"普通預金"', $csv);
        $this->assertStringContainsString('"未払金","me","営業部","対象外",10000,0,"仮払金","me"', $csv);
        $this->assertSame(3, substr_count($csv, "\r\n"));   // 仮払い・日当・仮払いの精算
        $again = JournalExport::build(now()->subDays(10)->toDateString(), now()->toDateString(), true);
        $this->assertSame(0, $again['rows'], '二度は出さない');
    }

    public function test_problems_and_no_rate(): void
    {
        $t = $this->trip(['nights' => 5]);
        $this->assertNotEmpty($t->problems());
        $other = User::create(['name' => 'x', 'email' => 'x@example.com', 'password' => 'x-password-1', 'role' => 'applicant', 'active' => true, 'grade' => '役員']);
        $t2 = $this->trip(['user_id' => $other->id]);
        $this->assertNull($t2->rate());
        $this->assertSame(0, $t2->perDiemTotal());
        TravelRate::create(['grade' => '', 'per_diem' => 1000, 'lodging_limit' => 0]);
        $this->assertSame(3000, $t2->fresh()->perDiemTotal());
        $this->assertNull($t2->fresh()->lodgingLimitTotal());
    }
}
