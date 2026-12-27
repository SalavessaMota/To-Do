<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use NotificationChannels\WebPush\HasPushSubscriptions;

/**
 * Utilizador da aplicação. O fuso horário decide que dia é "hoje" e a hora dos lembretes.
 * O email tem de ser verificado antes de se poder usar as tarefas (ver o middleware "verified" nas rotas).
 */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, Notifiable;

    public const DEFAULT_TIMEZONE = 'Europe/Lisbon';

    /**
     * Atributos que podem ser preenchidos em massa.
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
     * Atributos que não são enviados para o front-end.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        // Só interessam ao formulário de sugestões, que os recebe à parte
        'suggestion_city',
        'suggestion_interests',
    ];

    /**
     * Conversões de tipo dos atributos.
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

    protected static function booted(): void
    {
        // Apagar a conta apaga de vez as tarefas (incluindo as da reciclagem) e os respetivos anexos.
        // O "cascade" da base de dados não dispara eventos, por isso os ficheiros ficariam no disco.
        static::deleting(function (User $user): void {
            $user->tasks()->withTrashed()->lazyById()->each->forceDelete();
            $user->tags()->delete();
            $user->pushSubscriptions()->delete();
        });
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

    public function tags(): HasMany
    {
        return $this->hasMany(Tag::class);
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
