import createClient, { type Client, type ClientOptions } from 'openapi-fetch';

// `tsc` emits no output for the generated `schema.d.ts`, so the import goes
// through `../src/` and resolves the same way from `src/` and from `dist/`.
import type { components, paths } from '../src/schema.js';

export type { components, paths } from '../src/schema.js';

/** A typed fetch client for Spotlight's JSON API. */
export type SpotlightClient = Client<paths>;

/** A tracked event, as `spotlight.events.*` and `spotlight.track.store` answer it. */
export type TrackedEvent = components['schemas']['TrackedEventResource'];

/** A destination and how far it has been delivered, as `spotlight.destinations.index` lists it. */
export type Destination = components['schemas']['DestinationResource'];

/** What forgetting a user did, as `spotlight.users.forget` answers it. */
export type ForgottenUser = components['schemas']['ForgottenUserResource'];

/** The body `POST /track` takes. */
export type TrackBody = components['schemas']['StoreTrackedEventRequest'];

/** An event's properties: named values. Keys that name a secret are dropped by the server. */
export type TrackProperties = NonNullable<TrackBody['properties']>;

/**
 * Create a client for Spotlight's JSON API.
 *
 * `baseUrl` is the host's `spotlight.routes.prefix` URL, for example
 * `https://app.test/api/spotlight`: the client assumes no prefix.
 */
export function createSpotlightClient(options: ClientOptions & { baseUrl: string }): SpotlightClient {
  return createClient<paths>(options);
}

/** Where and how `track()` and `useTracking()` send events. */
export interface TrackingOptions {
  /** The host's `spotlight.routes.prefix` URL. Default: `/api/spotlight`, on the page's own origin. */
  baseUrl?: string;
  /**
   * Headers sent with each event, such as `Authorization: Bearer <token>`,
   * or a function that returns them, called for each request. None by
   * default: a same-origin app signed in through Passport's `laravel_token`
   * cookie needs none.
   */
  headers?: Record<string, string> | (() => Record<string, string> | Promise<Record<string, string>>);
  /** The fetch credentials mode. Default: `same-origin`. */
  credentials?: RequestCredentials;
  /** How many times `useTracking()` tries an event before giving up. Default: 3. */
  attempts?: number;
  /** Milliseconds before `useTracking()`'s first retry, doubled for each one after. Default: 500. */
  retryDelay?: number;
  /** Called with each failed attempt. Whatever it throws is swallowed. */
  onError?: (failure: TrackFailure) => void;
}

/** An event the server stored (202). */
export interface TrackSuccess {
  ok: true;
  event: TrackedEvent;
}

/**
 * An event that was not stored. `status` is the HTTP status, or `null`
 * when no response came back. `retryable` is true for a network error,
 * 408, 429 and 5xx: sending the same `message_id` again is safe.
 */
export interface TrackFailure {
  ok: false;
  status: number | null;
  retryable: boolean;
  error: unknown;
  /** Seconds the server asked to wait (`Retry-After`), when it did. */
  retryAfter?: number;
}

/** What `track()` answers. It never throws. */
export type TrackResult = TrackSuccess | TrackFailure;

/** The options with a default, always set once the defaults are merged in. */
type Settings = TrackingOptions & Required<Pick<TrackingOptions, 'baseUrl' | 'credentials' | 'attempts' | 'retryDelay'>>;

const DEFAULTS: Required<Pick<TrackingOptions, 'baseUrl' | 'credentials' | 'attempts' | 'retryDelay'>> = {
  baseUrl: '/api/spotlight',
  credentials: 'same-origin',
  attempts: 3,
  retryDelay: 500,
};

let configured: TrackingOptions = {};

/**
 * Set the options `track()` uses, and `useTracking()` starts from: call it
 * once, where the app starts (a Nuxt plugin, for one).
 */
export function configureTracking(options: TrackingOptions): void {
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
export async function track(
  event: string,
  properties?: TrackProperties,
  messageId?: string,
): Promise<TrackResult> {
  return send(settings(), event, properties, messageId);
}

/**
 * A Nuxt composable that tracks events for the signed-in user.
 *
 * Each `track()` makes one `message_id` and sends it with every attempt,
 * retrying network errors, 408, 429 and 5xx up to `attempts` times, so a
 * retried event is stored once. It never throws into the caller.
 */
export function useTracking(options: TrackingOptions = {}): {
  track: (event: string, properties?: TrackProperties) => Promise<TrackResult>;
} {
  return {
    track: async (event, properties) => {
      const merged = settings(options);
      const attempts = Number.isFinite(merged.attempts) ? Math.max(1, Math.floor(merged.attempts)) : DEFAULTS.attempts;
      const messageId = uuid();
      let result: TrackResult = { ok: false, status: null, retryable: false, error: undefined };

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
function settings(options: TrackingOptions = {}): Settings {
  const merged: TrackingOptions = { ...DEFAULTS };

  for (const layer of [configured, options]) {
    for (const [key, value] of Object.entries(layer)) {
      if (value !== undefined) {
        Object.assign(merged, { [key]: value });
      }
    }
  }

  return merged as Settings;
}

/** One `POST /track`, every error caught. */
async function send(
  settings: Settings,
  event: string,
  properties: TrackProperties | undefined,
  messageId: string | undefined,
): Promise<TrackResult> {
  let result: TrackResult;

  try {
    const headers = typeof settings.headers === 'function' ? await settings.headers() : settings.headers;
    const client = createSpotlightClient({ baseUrl: settings.baseUrl, credentials: settings.credentials });
    const body: TrackBody = { event, properties: properties ?? {}, ...(messageId === undefined ? {} : { message_id: messageId }) };

    const { data, error, response } = await client.POST('/track', {
      body,
      headers: { Accept: 'application/json', ...headers },
    });

    if (response.ok && data !== undefined) {
      return { ok: true, event: data.data };
    }

    result = failure(response.status, error ?? response.statusText, response.headers.get('Retry-After'));
  } catch (error) {
    result = { ok: false, status: null, retryable: true, error };
  }

  try {
    settings.onError?.(result);
  } catch {
    // A failing error handler must not break the caller either.
  }

  return result;
}

function failure(status: number, error: unknown, retryAfter: string | null): TrackFailure {
  const seconds = retryAfter === null ? Number.NaN : Number(retryAfter);

  return {
    ok: false,
    status,
    retryable: status === 408 || status === 429 || status >= 500,
    error,
    ...(Number.isFinite(seconds) && seconds >= 0 ? { retryAfter: seconds } : {}),
  };
}

function wait(milliseconds: number): Promise<void> {
  return new Promise((resolve) => setTimeout(resolve, Math.max(0, milliseconds)));
}

/** A version 4 uuid, from `crypto.randomUUID()` where the page has it (secure contexts only). */
function uuid(): string {
  const crypto = globalThis.crypto;

  if (typeof crypto?.randomUUID === 'function') {
    return crypto.randomUUID();
  }

  const bytes = new Uint8Array(16);

  if (typeof crypto?.getRandomValues === 'function') {
    crypto.getRandomValues(bytes);
  } else {
    for (let i = 0; i < bytes.length; i++) {
      bytes[i] = Math.floor(Math.random() * 256);
    }
  }

  bytes[6] = (bytes[6] & 0x0f) | 0x40;
  bytes[8] = (bytes[8] & 0x3f) | 0x80;

  const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');

  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}
