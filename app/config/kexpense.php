<?php

// Kurage 経費精算（kexpense）の設定（2026-12-10）
return [
    // 管理者にする人のメールアドレス（カンマ区切り）。ここに載っている人は、役割に関係なく管理者として扱う（最初の1人を作るため）
    'admin_emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('KEXPENSE_ADMIN_EMAILS', ''))))),

    // 仕訳の貸方（立て替えた経費を、あとで本人に払う）
    'credit_account' => (string) env('KEXPENSE_CREDIT_ACCOUNT', '未払金'),
    'credit_tax_label' => (string) env('KEXPENSE_CREDIT_TAX_LABEL', '対象外'),

    // 出張の仮払い（2026-12-23）: 渡したときは 借方 仮払金／貸方 普通預金、精算では 借方 未払金／貸方 仮払金
    'advance_account' => (string) env('KEXPENSE_ADVANCE_ACCOUNT', '仮払金'),
    'advance_pay_account' => (string) env('KEXPENSE_ADVANCE_PAY_ACCOUNT', '普通預金'),

    // 領収書のファイル（1つあたりの上限 KB）
    'receipt_max_kb' => (int) env('KEXPENSE_RECEIPT_MAX_KB', 8192),

    // 領収書の読み取り（OCR）。Kurage OCR Work（kocrwork・OSS の PaddleOCR）の URL。空なら読み取りの機能を出さない
    'ocr_url' => rtrim((string) env('KEXPENSE_OCR_URL', ''), '/'),
    'ocr_engine' => (string) env('KEXPENSE_OCR_ENGINE', 'paddleocr'),
    // Kurage OCR Work にログイン（KOCR_USERS）を付けたときの名前と合言葉。空なら送らない（2026-12-27）
    'ocr_user' => (string) env('KEXPENSE_OCR_USER', ''),
    'ocr_pass' => (string) env('KEXPENSE_OCR_PASS', ''),

    // AI の入口（POST /mcp）の合言葉。空なら HTTP の入口は使えない（SSH の入口 php artisan kexpense:mcp-call は使える）
    'mcp_token' => (string) env('KEXPENSE_MCP_TOKEN', ''),

    // 公開デモのときだけ true
    'demo' => (bool) env('KEXPENSE_DEMO', false),
    'demo_password' => (string) env('KEXPENSE_DEMO_PASSWORD', ''),
    // デモのログイン（役割ごと）
    'demo_users' => [
        'applicant' => 'shinsei@example.com',
        'approver' => 'shonin@example.com',
        'accountant' => 'keiri@example.com',
    ],
    // デモの説明ページから販売ページ（Kurage App Store）へのリンク
    'store_url' => (string) env('KEXPENSE_STORE_URL', 'https://kappstore.exbridge.jp/'),
];
