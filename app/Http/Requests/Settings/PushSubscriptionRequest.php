<?php

namespace App\Http\Requests\Settings;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Subscrição de notificações push de um browser (o objeto PushSubscription, tal como o browser o dá).
 */
class PushSubscriptionRequest extends FormRequest
{
    /**
     * Serviços de push dos browsers. O servidor faz pedidos ao endereço da subscrição, por isso
     * só se aceitam endereços destes serviços: um endereço qualquer serviria para pôr o servidor
     * a fazer pedidos a sítios escolhidos pelo utilizador.
     */
    public const PUSH_SERVICES = [
        'fcm.googleapis.com',
        'updates.push.services.mozilla.com',
        'notify.windows.com',
        'push.apple.com',
    ];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'endpoint' => ['bail', 'required', 'string', 'ascii', 'max:1024', 'url:https', $this->knownPushService()],
            'keys' => ['required', 'array'],
            // Chave pública do browser: ponto de curva P-256 não comprimido (65 octetos, começa por 0x04)
            'keys.p256dh' => ['bail', 'required', 'string', 'max:255', $this->base64Url(65, "\x04")],
            // Segredo de autenticação: 16 octetos
            'keys.auth' => ['bail', 'required', 'string', 'max:255', $this->base64Url(16)],
            'contentEncoding' => ['nullable', 'string', 'in:aesgcm,aes128gcm'],
        ];
    }

    /**
     * Só aceita endereços na porta normal do https, de um dos serviços de PUSH_SERVICES ou de um subdomínio deles.
     */
    private function knownPushService(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $host = strtolower((string) parse_url((string) $value, PHP_URL_HOST));

            // Só a porta normal do https: noutra porta, um endereço que nunca responde prendia o envio
            if (! in_array(parse_url((string) $value, PHP_URL_PORT), [null, 443], true)) {
                $fail('Este browser usa um serviço de notificações que a aplicação não conhece.');

                return;
            }

            foreach (self::PUSH_SERVICES as $service) {
                if ($host === $service || str_ends_with($host, '.'.$service)) {
                    return;
                }
            }

            $fail('Este browser usa um serviço de notificações que a aplicação não conhece.');
        };
    }

    /**
     * Uma chave mal formada faria falhar a cifra de todas as notificações do utilizador, por isso
     * confirma-se que é base64 (na variante para endereços ou na normal) com o tamanho certo.
     */
    private function base64Url(int $bytes, ?string $prefix = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($bytes, $prefix): void {
            $decoded = is_string($value) && preg_match('/^[A-Za-z0-9_\-+\/]+=*$/', $value)
                ? base64_decode(strtr($value, '-_', '+/'), true)
                : false;

            if ($decoded === false || strlen($decoded) !== $bytes || ($prefix !== null && ! str_starts_with($decoded, $prefix))) {
                $fail('Não foi possível ativar as notificações neste browser.');
            }
        };
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'endpoint.required' => 'Não foi possível ativar as notificações neste browser.',
            'endpoint.url' => 'Não foi possível ativar as notificações neste browser.',
            'keys.required' => 'Não foi possível ativar as notificações neste browser.',
            'keys.p256dh.required' => 'Não foi possível ativar as notificações neste browser.',
            'keys.auth.required' => 'Não foi possível ativar as notificações neste browser.',
        ];
    }
}
