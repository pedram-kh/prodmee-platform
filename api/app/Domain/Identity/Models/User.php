<?php

namespace App\Domain\Identity\Models;

use App\Domain\Identity\Enums\Locale;
use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Identity\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * One account per person, identified by email; no password (03-DATA-MODEL §2).
 *
 * @property string $id
 * @property string $email
 * @property string $name
 * @property PlatformRole $platform_role
 * @property UserStatus $status
 * @property Locale $locale
 * @property string|null $time_zone CH-010 P3: IANA; null = UTC on the server
 * @property Carbon|null $last_login_at
 * @property Carbon|null $email_verified_at
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuids, Notifiable;

    protected $fillable = ['email', 'name', 'platform_role', 'status', 'locale', 'time_zone'];

    protected $attributes = [
        'platform_role' => 'none',
        'status' => 'invited',
        'locale' => 'en',
    ];

    protected function casts(): array
    {
        return [
            'platform_role' => PlatformRole::class,
            'status' => UserStatus::class,
            'locale' => Locale::class,
            'last_login_at' => 'datetime',
            'email_verified_at' => 'datetime',
        ];
    }

    /**
     * Emails are stored trimmed and lowercased (the database also checks lower case).
     *
     * @return Attribute<string, string>
     */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $value) => self::normaliseEmail($value));
    }

    public static function normaliseEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public function isDisabled(): bool
    {
        return $this->status === UserStatus::Disabled;
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }
}
