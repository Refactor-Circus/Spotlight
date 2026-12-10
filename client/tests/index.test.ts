import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { configureTracking, track, useTracking, type TrackFailure } from '../src/index.js';

const BASE_URL = 'https://app.test/api/spotlight';
const MESSAGE_ID = '0b5f3c1e-8f9a-4c2d-9e7b-1a2b3c4d5e6f';
const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;

/** The JSON body `POST /track` answers 202 with. */
function accepted(id: string, event = 'Product Viewed'): Response {
  return Response.json(
    {
      data: {
        id,
        event,
        properties: {},
        user: { type: 'user', id: '1' },
        context: { source: 'client' },
        occurred_at: '2026-12-09T12:00:00+00:00',
      },
    },
    { status: 202 },
  );
}

function failed(status: number, headers: Record<string, string> = {}): Response {
  return Response.json({ message: 'Failed.' }, { status, headers });
}

/** A mocked global fetch, answering with each response in turn. */
function mockFetch(...answers: Array<Response | Error>) {
  const fetch = vi.fn(async (_request: Request): Promise<Response> => {
    const answer = answers.shift();

    if (answer === undefined) {
      throw new Error('No answer left in the mocked fetch.');
    }

    if (answer instanceof Error) {
      throw answer;
    }

    return answer;
  });

  vi.stubGlobal('fetch', fetch);

  return fetch;
}

/** The requests the mocked fetch received. */
function requests(fetch: ReturnType<typeof mockFetch>): Request[] {
  return fetch.mock.calls.map(([request]) => request);
}

async function bodies(fetch: ReturnType<typeof mockFetch>): Promise<Array<Record<string, unknown>>> {
  return Promise.all(requests(fetch).map(async (request) => (await request.clone().json()) as Record<string, unknown>));
}

beforeEach(() => {
  configureTracking({ baseUrl: BASE_URL, retryDelay: 0 });
});

afterEach(() => {
  configureTracking({});
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
});

describe('track()', () => {
  it('posts the event, its properties and the message id to /track', async () => {
    const fetch = mockFetch(accepted(MESSAGE_ID));

    const result = await track('Product Viewed', { product_id: 'p-1', price: 12.5 }, MESSAGE_ID);

    expect(fetch).toHaveBeenCalledTimes(1);

    const [request] = requests(fetch);

    expect(request.method).toBe('POST');
    expect(request.url).toBe(`${BASE_URL}/track`);
    expect(request.headers.get('Content-Type')).toBe('application/json');
    expect(request.headers.get('Accept')).toBe('application/json');
    expect(await bodies(fetch)).toEqual([
      { event: 'Product Viewed', properties: { product_id: 'p-1', price: 12.5 }, message_id: MESSAGE_ID },
    ]);
    expect(result).toEqual({ ok: true, event: expect.objectContaining({ id: MESSAGE_ID, event: 'Product Viewed' }) });
  });

  it('sends empty properties and no message id when given only a name', async () => {
    const fetch = mockFetch(accepted(MESSAGE_ID));

    await track('Signed In');

    expect(await bodies(fetch)).toEqual([{ event: 'Signed In', properties: {} }]);
  });

  it('sends the configured headers and credentials', async () => {
    const fetch = mockFetch(accepted(MESSAGE_ID));

    configureTracking({ baseUrl: BASE_URL, headers: async () => ({ Authorization: 'Bearer token-1' }), credentials: 'include' });

    await track('Signed In');

    const [request] = requests(fetch);

    expect(request.headers.get('Authorization')).toBe('Bearer token-1');
    expect(request.credentials).toBe('include');
  });

  it('answers a rejected event with its status, without retrying', async () => {
    const fetch = mockFetch(failed(422));

    const result = await track('Not Allowed', {}, MESSAGE_ID);

    expect(fetch).toHaveBeenCalledTimes(1);
    expect(result).toMatchObject({ ok: false, status: 422, retryable: false });
  });
});

describe('useTracking()', () => {
  it('reuses one message id across a retry', async () => {
    const fetch = mockFetch(failed(503), accepted(MESSAGE_ID));

    const result = await useTracking().track('Product Viewed', { product_id: 'p-1' });

    expect(fetch).toHaveBeenCalledTimes(2);

    const [first, second] = await bodies(fetch);

    expect(first.message_id).toMatch(UUID);
    expect(second.message_id).toBe(first.message_id);
    expect(second).toEqual(first);
    expect(result.ok).toBe(true);
  });

  it('retries a network error and a rate limit with the same message id', async () => {
    const fetch = mockFetch(new TypeError('Failed to fetch'), failed(429, { 'Retry-After': '0' }), accepted(MESSAGE_ID));

    const result = await useTracking().track('Product Viewed');

    expect(fetch).toHaveBeenCalledTimes(3);
    expect(new Set((await bodies(fetch)).map((body) => body.message_id)).size).toBe(1);
    expect(result.ok).toBe(true);
  });

  it('makes a new message id for each event', async () => {
    const fetch = mockFetch(accepted('a'), accepted('b'));
    const tracking = useTracking();

    await tracking.track('Product Viewed');
    await tracking.track('Product Viewed');

    const [first, second] = await bodies(fetch);

    expect(first.message_id).not.toBe(second.message_id);
  });

  it('does not retry an event the server rejected', async () => {
    const fetch = mockFetch(failed(422));

    const result = await useTracking().track('Not Allowed');

    expect(fetch).toHaveBeenCalledTimes(1);
    expect(result).toMatchObject({ ok: false, status: 422, retryable: false });
  });

  it('gives up after the configured attempts', async () => {
    const fetch = mockFetch(failed(500), failed(502), failed(503), accepted(MESSAGE_ID));

    const result = await useTracking({ attempts: 3 }).track('Product Viewed');

    expect(fetch).toHaveBeenCalledTimes(3);
    expect(result).toMatchObject({ ok: false, status: 503, retryable: true });
  });

  it('takes its own options over the configured ones', async () => {
    const fetch = mockFetch(accepted(MESSAGE_ID));

    await useTracking({ baseUrl: 'https://other.test/analytics' }).track('Product Viewed');

    expect(requests(fetch)[0].url).toBe('https://other.test/analytics/track');
  });
});

describe('errors', () => {
  it('never throw into the caller of track()', async () => {
    mockFetch(new TypeError('Failed to fetch'));

    await expect(track('Product Viewed')).resolves.toMatchObject({ ok: false, status: null, retryable: true });
  });

  it('never throw into the caller of useTracking()', async () => {
    mockFetch(new TypeError('Failed to fetch'), new TypeError('Failed to fetch'), new TypeError('Failed to fetch'));

    await expect(useTracking().track('Product Viewed')).resolves.toMatchObject({ ok: false, status: null });
  });

  it('report each failure to onError, and an onError that throws is swallowed too', async () => {
    mockFetch(failed(500), failed(500));
    const failures: TrackFailure[] = [];

    const result = await useTracking({
      attempts: 2,
      onError: (failure) => {
        failures.push(failure);
        throw new Error('The handler failed.');
      },
    }).track('Product Viewed');

    expect(result.ok).toBe(false);
    expect(failures.map((failure) => failure.status)).toEqual([500, 500]);
  });

  it('swallow a headers callback that throws', async () => {
    const fetch = mockFetch(accepted(MESSAGE_ID));

    configureTracking({
      baseUrl: BASE_URL,
      headers: () => {
        throw new Error('No token.');
      },
    });

    await expect(track('Product Viewed')).resolves.toMatchObject({ ok: false, status: null });
    expect(fetch).not.toHaveBeenCalled();
  });

  it('swallow a body that is not JSON', async () => {
    mockFetch(new Response('<html>Server Error</html>', { status: 500, headers: { 'Content-Type': 'text/html' } }));

    await expect(track('Product Viewed')).resolves.toMatchObject({ ok: false, status: 500 });
  });

  it('swallow a missing fetch', async () => {
    vi.stubGlobal('fetch', undefined);

    await expect(track('Product Viewed')).resolves.toMatchObject({ ok: false, status: null });
  });
});
