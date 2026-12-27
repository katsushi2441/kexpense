<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * 領収書の読み取りの取り次ぎ（2026-12-10）。
 * 文字を読むのは Kurage OCR Work（kocrwork・OSS の PaddleOCR。生成AIは使わない）。ここは画像を渡して、読んだ文字を返すだけ。
 * 読むのに数秒〜数十秒かかるので、受け付け（start）と結果の問い合わせ（show）を分けている。
 * 日付・金額などを拾うのは画面側（public/js/kexpense-ocr.js）。読んだ文字はこのシステムには保存しない。
 */
class OcrController extends Controller
{
    public function start(Request $request): JsonResponse
    {
        $base = (string) config('kexpense.ocr_url');
        if ($base === '') {
            return response()->json(['error' => '読み取りは設定されていません。'], 404);
        }
        $request->validate(['file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:'.(int) config('kexpense.receipt_max_kb')]]);
        $f = $request->file('file');
        try {
            $up = self::http(40)->attach('file', fopen($f->getRealPath(), 'r'), 'receipt.'.$f->extension())->post($base.'/api/upload');
            if (! $up->successful() || ! is_string($up->json('src'))) {
                return response()->json(['error' => '読み取りのサーバーがファイルを受け取れませんでした。'], 502);
            }
            $run = self::http(20)->post($base.'/api/run', ['src' => $up->json('src'), 'engines' => [(string) config('kexpense.ocr_engine')], 'llm' => 'none', 'profile' => 'text_only']);
            if ($run->status() === 429) {
                return response()->json(['error' => '読み取りが混み合っています。しばらくしてからお試しください。'], 429);
            }
            if (! $run->successful() || ! preg_match('/^[0-9a-f]{8,32}$/', (string) $run->json('job'))) {
                return response()->json(['error' => '読み取りを始められませんでした。'], 502);
            }
            return response()->json(['job' => $run->json('job')]);
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['error' => '読み取りのサーバーにつながりませんでした。'], 502);
        }
    }

    public function show(string $job): JsonResponse
    {
        $base = (string) config('kexpense.ocr_url');
        if ($base === '') {
            return response()->json(['error' => '読み取りは設定されていません。'], 404);
        }
        try {
            $r = self::http(20)->get($base.'/api/job/'.$job);
        } catch (\Throwable $e) {
            return response()->json(['state' => 'error'], 502);
        }
        if (! $r->successful()) {
            return response()->json(['state' => 'error'], $r->status() === 404 ? 404 : 502);
        }
        $state = (string) $r->json('state');
        if ($state === 'done') {
            $res = $r->json('results.0') ?: [];
            $text = (string) ($res['ocr']['text'] ?? '');
            return response()->json(['state' => $text !== '' ? 'done' : 'error', 'text' => mb_substr($text, 0, 8000)]);
        }
        return response()->json(['state' => in_array($state, ['error', 'failed'], true) ? 'error' : 'busy']);
    }

    /** OCR Work へ送る要求。KEXPENSE_OCR_USER を書いたときは、その名前と合言葉を Basic 認証で付ける（OCR Work の KOCR_USERS に合わせる）。 */
    private static function http(int $timeout): PendingRequest
    {
        $h = Http::timeout($timeout);
        $user = (string) config('kexpense.ocr_user');
        return $user !== '' ? $h->withBasicAuth($user, (string) config('kexpense.ocr_pass')) : $h;
    }
}
