<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    public const DEFAULT_TIMEZONE = 'Europe/Lisbon';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'timezone',
        'password',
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
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Devolve o fuso horário indicado se o PHP o conhecer; caso contrário, o fuso por omissão.
     * Aceita os nomes antigos (ex.: Asia/Calcutta) que alguns browsers ainda devolvem.
     */
    public static function resolveTimezone(?string $timezone): string
    {
        return $timezone !== null && in_array($timezone, timezone_identifiers_list(\DateTimeZone::ALL_WITH_BC), true)
            ? $timezone
            : self::DEFAULT_TIMEZONE;
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /**
     * Momento atual no fuso horário do utilizador.
     */
    public function localNow(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone ?: self::DEFAULT_TIMEZONE);
    }

    /**
     * Data de hoje (Y-m-d) no fuso horário do utilizador.
     */
    public function today(): string
    {
        return $this->localNow()->toDateString();
    }
}
