import createClient from 'openapi-fetch';
/**
 * Create a client for Spotlight's JSON API.
 *
 * `baseUrl` is the host's `spotlight.routes.prefix` URL, for example
 * `https://app.test/api/spotlight`: the client assumes no prefix.
 */
export function createSpotlightClient(options) {
    return createClient(options);
}
const DEFAULTS = {
    baseUrl: '/api/spotlight',
    credentials: 'same-origin',
    attempts: 3,
    retryDelay: 500,
};
let configured = {};
/**
 * Set the options `track()` uses, and `useTracking()` starts from: call it
 * once, where the app starts (a Nuxt plugin, for one).
 */
export function configureTracking(options) {
    configured = { ...options };
}
/**
 * Track an event for the signed-in user: one `POST /track`, no retry.
 *
 * The event must be on the host's `spotlight.client.events`. Pass a
 * `messageId` uuid, made once per event, and send it again on a retry so
 * the event is stored once. It never throws: a failure is answered as
 * `{ ok: false, ... }` and passed to `onError`.
 */
export async function track(event, properties, messageId) {
    return send(settings(), event, properties, messageId);
}
/**
 * A Nuxt composable that tracks events for the signed-in user.
 *
 * Each `track()` makes one `message_id` and sends it with every attempt,
 * retrying network errors, 408, 429 and 5xx up to `attempts` times, so a
 * retried event is stored once. It never throws into the caller.
 */
export function useTracking(options = {}) {
    return {
        track: async (event, properties) => {
            const merged = settings(options);
            const attempts = Number.isFinite(merged.attempts) ? Math.max(1, Math.floor(merged.attempts)) : DEFAULTS.attempts;
            const messageId = uuid();
            let result = { ok: false, status: null, retryable: false, error: undefined };
            for (let attempt = 1; attempt <= attempts; attempt++) {
                result = await send(merged, event, properties, messageId);
                if (result.ok || !result.retryable || attempt === attempts) {
                    break;
                }
                await wait(result.retryAfter !== undefined ? result.retryAfter * 1000 : merged.retryDelay * 2 ** (attempt - 1));
            }
            return result;
        },
    };
}
/** The defaults, then the configured options, then the given ones; an `undefined` option keeps what came before. */
function settings(options = {}) {
    const merged = { ...DEFAULTS };
    for (const layer of [configured, options]) {
        for (const [key, value] of Object.entries(layer)) {
            if (value !== undefined) {
                Object.assign(merged, { [key]: value });
            }
        }
    }
    return merged;
}
/** One `POST /track`, every error caught. */
async function send(settings, event, properties, messageId) {
    let result;
    try {
        const headers = typeof settings.headers === 'function' ? await settings.headers() : settings.headers;
        const client = createSpotlightClient({ baseUrl: settings.baseUrl, credentials: settings.credentials });
        const body = { event, properties: properties ?? {}, ...(messageId === undefined ? {} : { message_id: messageId }) };
        const { data, error, response } = await client.POST('/track', {
            body,
            headers: { Accept: 'application/json', ...headers },
        });
        if (response.ok && data !== undefined) {
            return { ok: true, event: data.data };
        }
        result = failure(response.status, error ?? response.statusText, response.headers.get('Retry-After'));
    }
    catch (error) {
        result = { ok: false, status: null, retryable: true, error };
    }
    try {
        settings.onError?.(result);
    }
    catch {
        // A failing error handler must not break the caller either.
    }
    return result;
}
function failure(status, error, retryAfter) {
    const seconds = retryAfter === null ? Number.NaN : Number(retryAfter);
    return {
        ok: false,
        status,
        retryable: status === 408 || status === 429 || status >= 500,
        error,
        ...(Number.isFinite(seconds) && seconds >= 0 ? { retryAfter: seconds } : {}),
    };
}
function wait(milliseconds) {
    return new Promise((resolve) => setTimeout(resolve, Math.max(0, milliseconds)));
}
/** A version 4 uuid, from `crypto.randomUUID()` where the page has it (secure contexts only). */
function uuid() {
    const crypto = globalThis.crypto;
    if (typeof crypto?.randomUUID === 'function') {
        return crypto.randomUUID();
    }
    const bytes = new Uint8Array(16);
    if (typeof crypto?.getRandomValues === 'function') {
        crypto.getRandomValues(bytes);
    }
    else {
        for (let i = 0; i < bytes.length; i++) {
            bytes[i] = Math.floor(Math.random() * 256);
        }
    }
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}
