<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string $email
 * @property string $password_hash
 * @property string|null $pin_hash
 * @property string $status
 */
#[Fillable(['name', 'email', 'password_hash', 'pin_hash', 'default_branch_id'])]
#[Hidden(['password_hash', 'pin_hash', 'totp_secret_enc', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public $incrementing = false;

    protected $keyType = 'string';

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    /**
     * Kode role yang dipegang user (gabungan seluruh assign, semua cabang).
     *
     * @return array<int, string>
     */
    public function roleCodes(): array
    {
        return $this->roles()->pluck('code')->unique()->values()->all();
    }

    /**
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(
            Role::class,
            'user_role_assignments',
            'user_id',
            'role_id',
        );
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password_hash' => 'hashed',
        ];
    }
}
