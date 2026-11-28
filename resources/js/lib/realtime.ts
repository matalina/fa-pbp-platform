/**
 * Live updates over Laravel Reverb (self-hosted websockets).
 *
 * The connection opens only in the browser, the first time something
 * listens, and goes to the site's own address: nginx passes /app on to
 * Reverb, so it is ws:// on the development server and wss:// behind the
 * live site's certificate with nothing to configure per server. The app
 * key comes from the page (it is public by design; the secret never
 * leaves the server). Private channels are authorised by
 * routes/channels.php, which applies the same visibility rules as pages.
 *
 * Nothing here runs during server-side rendering.
 */
import type Echo from 'laravel-echo';

type RealtimeConfig = { key: string } | null;

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

// eslint-disable-next-line @typescript-eslint/no-explicit-any
let echo: Echo<any> | null = null;
// eslint-disable-next-line @typescript-eslint/no-explicit-any
let connecting: Promise<Echo<any> | null> | null = null;

// eslint-disable-next-line @typescript-eslint/no-explicit-any
async function connect(config: RealtimeConfig): Promise<Echo<any> | null> {
    if (typeof window === 'undefined' || config === null || !config.key) {
        return null;
    }

    if (echo !== null) {
        return echo;
    }

    connecting ??= (async () => {
        const [{ default: EchoClass }, { default: Pusher }] = await Promise.all(
            [import('laravel-echo'), import('pusher-js')],
        );
        const secure = window.location.protocol === 'https:';
        const port = Number(window.location.port) || (secure ? 443 : 80);

        (window as unknown as { Pusher: unknown }).Pusher = Pusher;
        echo = new EchoClass({
            broadcaster: 'reverb',
            key: config.key,
            wsHost: window.location.hostname,
            wsPort: port,
            wssPort: port,
            forceTLS: secure,
            enabledTransports: ['ws', 'wss'],
            authEndpoint: '/broadcasting/auth',
            auth: { headers: { 'X-XSRF-TOKEN': xsrfToken() } },
        });

        return echo;
    })();

    return connecting;
}

/**
 * Listens for an event on a private channel. Returns a function that stops
 * listening (call it from onBeforeUnmount). Fails quietly: the page still
 * works without live updates.
 */
export function listenPrivate<T>(
    config: RealtimeConfig,
    channel: string,
    event: string,
    callback: (payload: T) => void,
): () => void {
    let stopped = false;
    let stop = (): void => {
        stopped = true;
    };

    void connect(config)
        .then((client) => {
            if (client === null || stopped) {
                return;
            }

            const subscription = client.private(channel);
            subscription.listen(event, callback);
            stop = () => {
                subscription.stopListening(event, callback);
            };
        })
        .catch(() => {
            // Live updates are a bonus; ignore connection failures.
        });

    return () => stop();
}

export type PrivateRoom = {
    /** Sends a client event to the channel's other listeners (typing…). */
    whisper: (event: string, data: Record<string, unknown>) => void;
    stop: () => void;
};

/**
 * Listens for several events and whispers on one private channel, and
 * lets the page whisper back (chat's "is typing"). Fails quietly like
 * listenPrivate.
 */
export function joinPrivate(
    config: RealtimeConfig,
    channel: string,
    events: Record<string, (payload: never) => void>,
    whispers: Record<string, (payload: never) => void> = {},
    onConnected?: () => void,
): PrivateRoom {
    let stopped = false;
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    let subscription: any = null;

    void connect(config)
        .then((client) => {
            if (client === null || stopped) {
                return;
            }

            subscription = client.private(channel);

            for (const [event, callback] of Object.entries(events)) {
                subscription.listen(event, callback);
            }

            for (const [event, callback] of Object.entries(whispers)) {
                subscription.listenForWhisper(event, callback);
            }

            // After a dropped connection comes back, catch up.
            client.connector.pusher?.connection?.bind('connected', () =>
                onConnected?.(),
            );
        })
        .catch(() => {
            // Live updates are a bonus; ignore connection failures.
        });

    return {
        whisper: (event, data) => subscription?.whisper(event, data),
        stop: () => {
            stopped = true;

            if (subscription !== null) {
                for (const [event, callback] of Object.entries(events)) {
                    subscription.stopListening(event, callback);
                }

                for (const event of Object.keys(whispers)) {
                    subscription.stopListeningForWhisper(event);
                }
            }

            echo?.leave(channel);
        },
    };
}

/** The member's unread count changed (App\Events\NotificationsChanged). */
export const NOTIFICATIONS_CHANGED = '.notifications.changed';
