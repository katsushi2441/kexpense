{{-- 明細の中: いま付けた領収書の画像と、読み取りの知らせ。
     ファイルの欄は画面が描き直されるとプレビューが消えるので、入れた値と見比べられるように、ここに画像を出し続ける。
     読み取り（OCR）は KEXPENSE_OCR_URL があるときだけ動く --}}
@php $ocr = config('kexpense.ocr_url') !== ''; @endphp
<div x-data="kxReceiptOcr(@js($getStatePath()), @js($ocr ? route('ocr.start') : null), @js(url('/ocr')))" x-show="state !== 'idle' || preview" x-cloak>
    <div x-show="state !== 'idle'"
         x-bind:style="'border-radius:8px;padding:8px 12px;font-size:13.5px;line-height:1.7;border:1px solid ' + (state === 'done' ? '#99f6e4;background:#f0fdfa;color:#134e4a' : state === 'busy' ? '#e5e7eb;background:#f9fafb;color:#374151' : '#fde68a;background:#fffbeb;color:#78350f')">
        <span x-text="msg"></span>
    </div>
    <template x-if="preview">
        <img x-bind:src="preview" alt="いま付けた領収書" style="display:block;margin:8px auto 0;max-width:100%;max-height:420px;height:auto;object-fit:contain;border:1px solid #e5e7eb;border-radius:8px;background:#fff">
    </template>
</div>
