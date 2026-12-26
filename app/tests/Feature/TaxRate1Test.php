<?php

namespace Tests\Feature;

use App\Console\Commands\InitCategories;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Models\ExpenseCategory;
use App\Models\Report;
use App\Models\User;
use App\Services\JournalExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** 飲食料品の消費税率 1%（2027-04-01〜2029-03-31） */
class TaxRate1Test extends TestCase
{
    use RefreshDatabase;

    private User $acc;

    protected function setUp(): void
    {
        parent::setUp();
        InitCategories::insert();
        $this->acc = User::create(['name' => 'acc', 'email' => 'acc@example.com', 'password' => 'x-password-1', 'role' => 'accountant', 'active' => true]);
    }

    private function report(string $code, int $amount, string $usedOn, string $status = 'checked'): Report
    {
        $r = Report::create(['no' => 'EX-T-'.$code.'-'.$usedOn, 'user_id' => $this->acc->id, 'title' => 't', 'status' => $status, 'checked_at' => '2027-04-30 10:00:00']);
        $r->items()->create(['used_on' => $usedOn, 'category_id' => ExpenseCategory::where('code', $code)->value('id'), 'amount' => $amount]);
        return $r->fresh();
    }

    private function csv(): string { return mb_convert_encoding(JournalExport::build('2027-04-01', '2027-04-30', false)['csv'], 'UTF-8', 'SJIS-win'); }

    public function test_tax_amount_and_past_stays(): void
    {
        $this->assertSame(21, $this->report('FOOD1', 2160, '2027-04-02')->items[0]->taxAmount());
        $this->assertSame(160, $this->report('FOOD', 2160, '2027-03-30')->items[0]->taxAmount());
        $this->assertSame(0, $this->report('FOOD1', 50, '2027-04-03')->items[0]->taxAmount());
    }

    public function test_journal_waits_for_tax_label(): void
    {
        $r = $this->report('FOOD1', 2020, '2027-04-02');
        try {
            $this->csv();
            $this->fail('税区分の名前が無いのに CSV が出た');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('お茶・飲食料品 1%', $e->getMessage());
        }
        $this->assertNull($r->fresh()->journal_exported_at);
        ExpenseCategory::where('code', 'FOOD1')->update(['tax_label' => '見本1%']);
        $this->assertStringContainsString('"見本1%",2020,20,', $this->csv());
        $this->assertNotNull($r->fresh()->journal_exported_at);
    }

    public function test_journal_without_1_percent_is_as_before(): void
    {
        $this->report('FOOD', 2160, '2027-03-30');
        $this->assertStringContainsString('"課対仕入込軽減8%",2160,160,', $this->csv());
    }

    public function test_note_when_date_and_rate_differ(): void
    {
        foreach ([['FOOD1', '2027-03-31', true], ['FOOD1', '2027-04-01', false], ['FOOD1', '2029-03-31', false], ['FOOD1', '2029-04-01', true],
            ['FOOD', '2027-03-31', false], ['FOOD', '2027-04-01', true], ['FOOD', '2029-04-01', false], ['SUP', '2027-04-01', false]] as [$c, $d, $want]) {
            $this->assertSame($want, $this->report($c, 1000, $d)->items[0]->rateNote() !== null, "$c $d");
        }
    }

    public function test_rate_of_used_category_is_locked_on_screen(): void
    {
        $this->actingAs($this->acc);
        $food = ExpenseCategory::where('code', 'FOOD')->first();
        $edit = fn (array $f) => Livewire::test(EditCategory::class, ['record' => $food->id])->fillForm($f)->call('save');
        $this->report('FOOD', 1080, '2027-03-30', 'draft');
        $edit(['tax_rate' => 1])->assertHasNoFormErrors();
        $food->fresh()->update(['tax_rate' => 8]);
        $this->report('FOOD', 1080, '2027-03-29', 'submitted');
        $edit(['tax_rate' => 1])->assertHasFormErrors(['tax_rate']);
        $this->assertSame(8, (int) $food->fresh()->tax_rate);
        $edit(['name' => 'お茶 8%・3月まで'])->assertHasNoFormErrors();
        $this->assertSame('お茶 8%・3月まで', $food->fresh()->name);
    }
}
