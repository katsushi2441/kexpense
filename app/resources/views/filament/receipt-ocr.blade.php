{{-- 領収書の読み取りの知らせ（明細の中）。同じ明細の領収書の欄にファイルが付くと、読み取って空いている欄に入れる --}}
<div x-data="kxReceiptOcr(@js($getStatePath()), @js(route('ocr.start')), @js(url('/ocr')))" x-show="state !== 'idle'" x-cloak
     x-bind:style="'border-radius:8px;padding:8px 12px;font-size:13.5px;line-height:1.7;border:1px solid ' + (state === 'done' ? '#99f6e4;background:#f0fdfa;color:#134e4a' : state === 'busy' ? '#e5e7eb;background:#f9fafb;color:#374151' : '#fde68a;background:#fffbeb;color:#78350f')">
    <span x-text="msg"></span>
</div>
