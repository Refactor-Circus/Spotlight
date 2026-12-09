import { type Client, type ClientOptions } from 'openapi-fetch';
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
export declare function createSpotlightClient(options: ClientOptions & {
    baseUrl: string;
}): SpotlightClient;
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
/**
 * Set the options `track()` uses, and `useTracking()` starts from: call it
 * once, where the app starts (a Nuxt plugin, for one).
 */
export declare function configureTracking(options: TrackingOptions): void;
/**
 * Track an event for the signed-in user: one `POST /track`, no retry.
 *
 * The event must be on the host's `spotlight.client.events`. Pass a
 * `messageId` uuid, made once per event, and send it again on a retry so
 * the event is stored once. It never throws: a failure is answered as
 * `{ ok: false, ... }` and passed to `onError`.
 */
export declare function track(event: string, properties?: TrackProperties, messageId?: string): Promise<TrackResult>;
/**
 * A Nuxt composable that tracks events for the signed-in user.
 *
 * Each `track()` makes one `message_id` and sends it with every attempt,
 * retrying network errors, 408, 429 and 5xx up to `attempts` times, so a
 * retried event is stored once. It never throws into the caller.
 */
export declare function useTracking(options?: TrackingOptions): {
    track: (event: string, properties?: TrackProperties) => Promise<TrackResult>;
};
