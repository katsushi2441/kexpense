<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'department_id', 'employee_code', 'active', 'grade'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'active' => 'boolean',
        ];
    }

    public const ROLES = ['applicant' => '申請者', 'approver' => '承認者', 'accountant' => '経理', 'admin' => '管理者'];

    public function department(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(Department::class); }

    /** 管理者: 役割が管理者の人と、.env の KEXPENSE_ADMIN_EMAILS に載っている人（最初の1人を作るため） */
    public function isAdmin(): bool
    {
        return $this->role === 'admin' || in_array(strtolower($this->email), array_map('strtolower', (array) config('kexpense.admin_emails', [])), true);
    }

    /** 経理の仕事（確認・支払い・仕訳の出力）ができる人 */
    public function isAccounting(): bool { return $this->role === 'accountant' || $this->isAdmin(); }

    public function roleLabel(): string { return $this->isAdmin() ? self::ROLES['admin'] : (self::ROLES[$this->role] ?? $this->role); }

    /** 入れる人: 使える（active）社員。本番（APP_ENV=production）では、これが無いと Filament はだれも入れない（403） */
    public function canAccessPanel(Panel $panel): bool
    {
        return (bool) $this->active;
    }
}
