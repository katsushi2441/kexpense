<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** 領収書の読み取り: Kurage OCR Work にログインを付けたとき、名前と合言葉を Basic 認証で送る（2026-12-27） */
class OcrAuthTest extends TestCase
{
    use RefreshDatabase;

    private function fakeOcr(): void
    {
        Http::fake([
            'ocr.test/api/upload' => Http::response(['src' => 'up/x.png']),
            'ocr.test/api/run' => Http::response(['job' => 'abcdef0123456789']),
            'ocr.test/api/job/*' => Http::response(['state' => 'done', 'results' => [['ocr' => ['text' => '領収書 1,100円']]]]),
        ]);
    }

    private static function png(): UploadedFile
    {
        // 1×1 の PNG（GD が無くても作れるように中身を直に持つ）
        return UploadedFile::fake()->createWithContent('r.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
    }

    private function user(): User
    {
        return User::create(['name' => 'me', 'email' => 'me@example.com', 'password' => 'x-password-1', 'role' => 'applicant', 'active' => true]);
    }

    public function test_sends_basic_auth_when_user_is_set(): void
    {
        config(['kexpense.ocr_url' => 'http://ocr.test', 'kexpense.ocr_user' => 'kexpense', 'kexpense.ocr_pass' => 'pass-1']);
        $this->fakeOcr();
        $u = $this->user();
        $this->actingAs($u)->post('/ocr', ['file' => self::png()])->assertOk()->assertJson(['job' => 'abcdef0123456789']);
        $this->actingAs($u)->get('/ocr/abcdef0123456789')->assertOk()->assertJson(['state' => 'done']);
        $want = 'Basic '.base64_encode('kexpense:pass-1');
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', $want));
        Http::assertNotSent(fn (Request $r) => ! $r->hasHeader('Authorization', $want));
    }

    public function test_sends_no_auth_when_user_is_empty(): void
    {
        config(['kexpense.ocr_url' => 'http://ocr.test', 'kexpense.ocr_user' => '', 'kexpense.ocr_pass' => '']);
        $this->fakeOcr();
        $this->actingAs($this->user())->post('/ocr', ['file' => self::png()])->assertOk();
        Http::assertNotSent(fn (Request $r) => $r->hasHeader('Authorization'));
    }
}
