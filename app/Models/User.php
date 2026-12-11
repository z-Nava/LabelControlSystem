<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    public const AVAILABLE_MODULE_PERMISSIONS = [
        'master',
        'labels',
        'dummy',
        'oracle',
    ];

    public const AVAILABLE_SPECIAL_PERMISSIONS = [
        'master_manual',
    ];

    public const PERMISSION_LABELS = [
        'master' => 'Master',
        'labels' => 'Seriales y etiquetas',
        'dummy' => 'Dummy QR',
        'oracle' => 'Oracle',
        'master_manual' => 'Master Manual',
    ];

    public const PRODUCTION_POSITIONS = [
        'operator' => 'Operador',
        'utility' => 'Utility',
        'leader' => 'Líder',
    ];

    use Notifiable;

    protected $fillable = [
        'employee_no',
        'name',
        'password',
        'is_active',
        'module_permissions',
        'last_login_at',
        'shift_id',
        'production_line_id',
        'position',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'last_login_at' => 'datetime',
        'module_permissions' => 'array',
    ];

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user');
    }

    public function hasRole(string $roleName): bool
    {
        if ($this->relationLoaded('roles')) {
            return $this->roles->contains('name', $roleName);
        }

        return $this->roles()->where('name', $roleName)->exists();
    }

    public function hasModuleAccess(string $module): bool
    {
        if ($this->hasRole('admin') && session('auth_access_mode') === 'admin') {
            return true;
        }

        return $this->hasLabelRoomModuleAccess($module);
    }

    public function hasLabelRoomModuleAccess(string $module): bool
    {
        if (! $this->hasRole('label_room')) {
            return false;
        }

        $permissions = $this->module_permissions;

        if (in_array($module, self::AVAILABLE_SPECIAL_PERMISSIONS, true)) {
            return in_array($module, $permissions ?? [], true)
                && $this->hasLabelRoomModuleAccess('master');
        }

        $configuredModulePermissions = array_intersect(
            $permissions ?? [],
            self::AVAILABLE_MODULE_PERMISSIONS,
        );

        if (empty($configuredModulePermissions)) {
            return true;
        }

        return in_array($module, $configuredModulePermissions, true);
    }

    public function isLabelRoomLeader(): bool
    {
        return $this->is_active
            && $this->hasRole('label_room')
            && $this->hasRole('label_room_leader');
    }

    public static function permissionLabel(string $permission): string
    {
        return self::PERMISSION_LABELS[$permission] ?? $permission;
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function productionLine(): BelongsTo
    {
        return $this->belongsTo(ProductionLine::class);
    }

    public function hasCompleteKioskProfile(): bool
    {
        return filled($this->name)
            && $this->shift_id !== null
            && $this->production_line_id !== null
            && array_key_exists((string) $this->position, self::PRODUCTION_POSITIONS);
    }

    public function isRegisteredForKiosk(): bool
    {
        return $this->hasRole('kiosk') && $this->hasCompleteKioskProfile();
    }

    public function getShiftLabelAttribute(): ?string
    {
        if (! $this->shift) {
            return null;
        }

        return 'Shift '.$this->shift->code;
    }

    public function getPositionLabelAttribute(): ?string
    {
        return self::PRODUCTION_POSITIONS[$this->position] ?? null;
    }
}
