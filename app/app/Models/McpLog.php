<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** AI の操作記録（MCP で呼ばれた道具・引数・結果）。2026-11-28 */
class McpLog extends Model
{
    protected $fillable = ['tool', 'arguments', 'ok', 'message', 'client', 'ip'];

    protected function casts(): array
    {
        return ['arguments' => 'array', 'ok' => 'boolean'];
    }
}
