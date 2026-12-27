import axios from 'axios';

/**
 * Notificações push do browser (lembretes de tarefas).
 * A subscrição é criada pelo browser com a chave pública do servidor e guardada no servidor,
 * que a usa para enviar os lembretes. O service worker da aplicação mostra a notificação.
 */

/** O browser tem tudo o que é preciso (service worker, Push API e notificações). */
export function pushSupported(): boolean {
    return typeof window !== 'undefined' && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
}

/** Estado da permissão: 'default' (ainda não perguntado), 'granted' ou 'denied'. */
export function pushPermission(): NotificationPermission {
    return pushSupported() ? Notification.permission : 'denied';
}

// A chave pública vem em base64 "url-safe"; o browser precisa dela em bytes
function keyToBytes(key: string): Uint8Array {
    const padded = key.padEnd(key.length + ((4 - (key.length % 4)) % 4), '=');
    const raw = atob(padded.replace(/-/g, '+').replace(/_/g, '/'));

    return Uint8Array.from(raw, (char) => char.charCodeAt(0));
}

function sameBytes(a: Uint8Array, b: Uint8Array): boolean {
    return a.length === b.length && a.every((byte, index) => byte === b[index]);
}

/**
 * O service worker é registado ao abrir a aplicação; aqui espera-se que esteja pronto.
 * Se o registo falhou (armazenamento bloqueado, erro no ficheiro), a espera nunca acabaria: desiste-se ao fim de 5 s.
 */
async function registration(): Promise<ServiceWorkerRegistration> {
    return Promise.race([
        navigator.serviceWorker.ready,
        new Promise<never>((_, reject) => setTimeout(() => reject(new Error('O service worker não ficou pronto.')), 5000)),
    ]);
}

/** A subscrição deste browser, se existir. */
export async function currentSubscription(): Promise<PushSubscription | null> {
    if (!pushSupported()) return null;

    return (await registration()).pushManager.getSubscription();
}

/** Impressão digital (SHA-256, em hexadecimal) do endereço de uma subscrição, igual à que o servidor calcula. */
export async function endpointHash(subscription: PushSubscription): Promise<string> {
    const digest = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(subscription.endpoint));

    return Array.from(new Uint8Array(digest), (byte) => byte.toString(16).padStart(2, '0')).join('');
}

/**
 * Pede a permissão (se ainda não foi dada), cria a subscrição e guarda-a no servidor.
 * Devolve falso se o utilizador recusar a permissão.
 */
export async function enablePush(publicKey: string): Promise<boolean> {
    if ((await Notification.requestPermission()) !== 'granted') {
        return false;
    }

    const worker = await registration();
    const key = keyToBytes(publicKey);

    let subscription = await worker.pushManager.getSubscription();

    // Uma subscrição criada com outra chave do servidor (as chaves mudaram) nunca receberia nada: cria-se de novo
    const usedKey = subscription?.options.applicationServerKey;

    if (subscription && usedKey && !sameBytes(new Uint8Array(usedKey), key)) {
        await subscription.unsubscribe();
        subscription = null;
    }

    subscription ??= await worker.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });

    try {
        // Se a subscrição já existia no servidor para outra conta (browser partilhado), passa para esta
        await axios.post(route('push-subscriptions.store'), {
            ...subscription.toJSON(),
            contentEncoding: PushManager.supportedContentEncodings?.[0] ?? 'aes128gcm',
        });
    } catch (error) {
        // O servidor não a guardou: não fica uma subscrição no browser que nunca recebe nada
        await subscription.unsubscribe();

        throw error;
    }

    return true;
}

/** Apaga a subscrição deste browser, no servidor e no browser. */
export async function disablePush(): Promise<void> {
    const subscription = await currentSubscription();

    if (!subscription) return;

    await axios.delete(route('push-subscriptions.destroy'), { data: { endpoint: subscription.endpoint } });
    await subscription.unsubscribe();
}

/**
 * Ao terminar sessão, este browser deixa de receber os lembretes da conta: num computador partilhado,
 * a pessoa seguinte veria os títulos das tarefas. Nunca impede a saída: se falhar ou demorar mais de 3 s, segue-se em frente.
 */
export async function disablePushOnLogout(): Promise<void> {
    if (!pushSupported()) return;

    try {
        await Promise.race([disablePush(), new Promise((resolve) => setTimeout(resolve, 3000))]);
    } catch {
        // A sessão acaba na mesma
    }
}
