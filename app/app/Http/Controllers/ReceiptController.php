<?php

namespace App\Http\Controllers;

use App\Models\ReportItem;
use Illuminate\Support\Facades\Storage;

/** 領収書を見せる（2026-12-10）。ファイルは公開フォルダの外にあり、その申請を見られる人（本人・承認する人・経理・管理者）にだけ返す */
class ReceiptController extends Controller
{
    public function __invoke(ReportItem $item)
    {
        $u = auth()->user();
        abort_unless($u && $u->active && $item->report && $item->report->canView($u), 403);
        abort_unless($item->receipt_path && Storage::disk('local')->exists($item->receipt_path), 404);
        $ext = strtolower(pathinfo($item->receipt_path, PATHINFO_EXTENSION));
        $types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'heic' => 'image/heic', 'pdf' => 'application/pdf'];
        abort_unless(isset($types[$ext]), 404);
        return response(Storage::disk('local')->get($item->receipt_path), 200, [
            'Content-Type' => $types[$ext],
            'Content-Disposition' => 'inline; filename="receipt-'.$item->id.'.'.$ext.'"',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; object-src 'self'; sandbox",
        ]);
    }
}
