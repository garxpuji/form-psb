<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory;
    use Notifiable;

    /**
     * Roles that may open the admin panel.
     *
     * @var list<string>
     */
    public const PANEL_ROLES = ['admin', 'admin_psb'];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'password',
        'role',
        'telegram_group_id',
        'is_active',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'telegram_group_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Determine whether the user has the admin role.
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Determine whether the user may open the admin panel (users and backups stay admin only).
     */
    public function canAccessPanel(): bool
    {
        return in_array($this->role, self::PANEL_ROLES, true);
    }

    /**
     * Determine whether the user may open and submit the PSB form.
     */
    public function canOpenPsbForm(): bool
    {
        return $this->role !== 'admin_psb';
    }

    /**
     * Route name of the first page shown to this user after login.
     */
    public function homeRoute(): string
    {
        return $this->canOpenPsbForm() ? 'psb.create' : 'admin.dashboard';
    }

    /**
     * Role name as displayed in the interface.
     */
    public function roleLabel(): string
    {
        return strtoupper(str_replace('_', ' ', (string) $this->role));
    }

    /**
     * Assigned Telegram group for PSB report routing.
     *
     * @return BelongsTo<TelegramGroup, $this>
     */
    public function telegramGroup(): BelongsTo
    {
        return $this->belongsTo(TelegramGroup::class, 'telegram_group_id');
    }

    /**
     * PSB installation orders submitted by this user.
     *
     * @return HasMany<PsbOrder, $this>
     */
    public function psbOrders(): HasMany
    {
        return $this->hasMany(PsbOrder::class, 'user_id');
    }
}
