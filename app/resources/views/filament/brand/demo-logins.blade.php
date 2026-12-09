{{-- 公開デモのログイン（役割ごと）。押すと、メールとパスワードが入る --}}
@php $pw = config('kexpense.demo_password'); $who = ['applicant' => '申請する人', 'approver' => '承認する人', 'accountant' => '経理']; @endphp
<div style="background:#f0fdfa;border:1px solid #99f6e4;border-radius:8px;padding:10px 12px;font-size:13.5px;color:#134e4a;line-height:1.8">
    <b>デモ用のログイン</b>（押すとメールとパスワードが入ります）
    @foreach (config('kexpense.demo_users') as $role => $mail)
        <div><button type="button" onclick="(function(){var e=document.querySelector('input[type=email]'),p=document.querySelector('input[type=password]');e.value='{{ $mail }}';e.dispatchEvent(new Event('input',{bubbles:true}));p.value='{{ $pw }}';p.dispatchEvent(new Event('input',{bubbles:true}));})()"
            style="text-decoration:underline;color:#0f766e;background:none;border:0;padding:0;cursor:pointer;font:inherit">{{ $who[$role] }}</button>：{{ $mail }}</div>
    @endforeach
    パスワード：<b>{{ $pw }}</b>
</div>
