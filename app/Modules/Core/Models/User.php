<?php

namespace App\Modules\Core\Models;

use App\Modules\Admin\Models\Attendance;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Core\Authorization\Permissions;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[UseFactory(UserFactory::class)]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'mfa_enabled' => 'boolean',
            'is_active' => 'boolean',
            'commission_rate' => 'decimal:2',
            'monthly_target' => 'decimal:2',
            'salary' => 'decimal:2',
        ];
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function attendances()
    {
        return $this->hasMany(Attendance::class);
    }

    public function salesInvoices()
    {
        return $this->hasMany(Invoice::class, 'salesperson_id');
    }

    /**
     * True for every role while "Enforce role permissions" is off (upstream behaviour).
     *
     * @param  string|list<string>  $roles
     */
    public function hasRole(string|array $roles): bool
    {
        if (! Permissions::enforced()) {
            return true;
        }

        return $this->role === 'admin' || in_array($this->role, (array) $roles, true);
    }

    public function canUseModule(string $module): bool
    {
        return Permissions::allows($this, $module);
    }

    /** May delete, cancel or approve in the module. */
    public function canManage(string $module): bool
    {
        return Permissions::allowsManage($this, $module);
    }
}
