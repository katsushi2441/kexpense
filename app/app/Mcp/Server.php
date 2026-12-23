<?php

namespace App\Mcp;

use App\Models\McpLog;

/**
 * MCP の処理（JSON-RPC 1通ぶん）。2026-12-11
 * 入口は2つあり、どちらもここを通る:
 *  - HTTP: POST /mcp（McpController。合言葉で守る）
 *  - SSH : php artisan kexpense:mcp-call（手元の mcp/kexpense_mcp_ssh.php が SSH で呼ぶ）
 * 呼ばれた道具は、成功も失敗もすべて mcp_logs に残す（画面「AIの操作記録」）。
 */
class Server
{
    public static function handle(array $m, string $client = 'AI', ?string $ip = null): ?array
    {
        $id = $m['id'] ?? null;
        $method = (string) ($m['method'] ?? '');
        $params = (array) ($m['params'] ?? []);
        if ($id === null && str_starts_with($method, 'notifications/')) {
            return null;
        }
        switch ($method) {
            case 'initialize':
                return ['jsonrpc' => '2.0', 'id' => $id, 'result' => [
                    'protocolVersion' => (string) ($params['protocolVersion'] ?? '2025-06-18'),
                    'capabilities' => ['tools' => (object) []],
                    'serverInfo' => ['name' => 'Kurage 経費精算', 'version' => '0.1'],
                    'instructions' => (config('kexpense.demo') ? 'これは公開デモで、データはすべて見本です。' : '')
                        .'経費の申請を読む・点検する窓口です。承認・差し戻し・経理の確認・支払いは人が画面で行い、AI にはできません。'
                        .'AI ができるのは、読む（申請・明細・記録・集計）、点検する（expense_check）、申請にメモを残す（expense_note・状態は変わらない）、'
                        .'本人の下書きを作る（expense_draft・領収書を付けて申請するのは本人）の4つです。'
                        .'出張は、出張の申請と旅費規程を読み（expense_trips・expense_trip・expense_travel_rates）、精算の申請を規程と比べて点検し（expense_check）、本人の出張の申請の下書きを作れます（expense_trip_draft）。仮払いを渡すのは経理が画面で行います。'
                        .'金額・日付・支払先は、領収書やメールなど資料にあるものだけを使い、推測で埋めないでください。'
                        .'点検で見つけたことは、決めつけずに「確かめてほしいこと」として利用者に伝えてください。',
                ]];
            case 'ping':
                return ['jsonrpc' => '2.0', 'id' => $id, 'result' => (object) []];
            case 'tools/list':
                return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['tools' => Tools::definitions()]];
            case 'tools/call':
                $name = (string) ($params['name'] ?? '');
                $args = (array) ($params['arguments'] ?? []);
                try {
                    [$result, $summary] = Tools::call($name, $args, $client);
                    McpLog::create(['tool' => $name, 'arguments' => $args, 'ok' => true, 'message' => $summary, 'client' => $client, 'ip' => $ip]);
                    return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['content' => [['type' => 'text', 'text' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]]]];
                } catch (\Throwable $e) {
                    McpLog::create(['tool' => $name, 'arguments' => $args, 'ok' => false, 'message' => $e->getMessage(), 'client' => $client, 'ip' => $ip]);
                    return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['isError' => true, 'content' => [['type' => 'text', 'text' => $e->getMessage()]]]];
                }
        }
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32601, 'message' => 'その操作はありません: '.$method]];
    }
}
