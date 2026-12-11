<?php

namespace App\Console\Commands;

use App\Mcp\Server;
use Illuminate\Console\Command;

/**
 * MCP の SSH の入口（2026-11-28）。標準入力から JSON-RPC を1行ずつ読み、返事を1行ずつ書く。
 * 手元の mcp/kexpense_mcp_ssh.php が、heteml に SSH で入ってこのコマンドを動かす。
 * SSH に入れるのは当社だけなので、合言葉は要らない（SSH の鍵・パスワードで守られている）。
 */
class McpCall extends Command
{
    protected $signature = 'kexpense:mcp-call {--client=Claude Code（SSH）}';

    protected $description = 'MCP の JSON-RPC を標準入力から読み、返事を標準出力に書く';

    public function handle(): int
    {
        while (($line = fgets(STDIN)) !== false) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $msg = json_decode($line, true);
            if (! is_array($msg)) {
                $this->output->writeln(json_encode(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32700, 'message' => 'JSON として読めません']]));
                continue;
            }
            $r = Server::handle($msg, (string) $this->option('client'), 'ssh');
            if ($r !== null) {
                $this->output->writeln(json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }
        }
        return self::SUCCESS;
    }
}
