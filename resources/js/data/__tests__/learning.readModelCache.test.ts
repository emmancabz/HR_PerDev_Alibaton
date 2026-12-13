import { beforeEach, describe, expect, it, vi } from 'vitest';
import axios from 'axios';
import { createReadModelStateCache } from '../readModelStateCache';
import { learningClient } from '../learningClient';
import { trainingClient } from '../trainingClient';
import { successionClient } from '../successionClient';
import { recognitionClient } from '../recognitionClient';

vi.mock('axios', () => ({
    default: {
        get: vi.fn(),
        post: vi.fn(),
        put: vi.fn(),
        delete: vi.fn(),
    },
}));

vi.mock('../learning', () => ({
    normalizeLearningState: (state: unknown) => state,
}));

vi.mock('../training', () => ({
    normalizeTrainingState: (state: unknown) => state,
}));

vi.mock('../succession', () => ({
    normalizeSuccessionState: (state: unknown) => state,
}));

vi.mock('../recognition', () => ({
    normalizeRecognitionState: (state: unknown) => state,
}));

function deferred<T>() {
    let resolve!: (value: T) => void;
    let reject!: (reason: unknown) => void;

    const promise = new Promise<T>((yes, no) => {
        resolve = yes;
        reject = no;
    });

    return { promise, resolve, reject };
}

function response(value: unknown) {
    return { data: { data: value } };
}

beforeEach(() => vi.resetAllMocks());

describe('Shared read-model cache protection', () => {
    it('deduplicates ordinary concurrent reads', async () => {
        const cache = createReadModelStateCache<string>();
        const pending = deferred<string>();
        const fetch = vi.fn(() => pending.promise);

        const first = cache.read(fetch);
        const second = cache.read(fetch);

        expect(fetch).toHaveBeenCalledTimes(1);
        expect(first).toBe(second);

        pending.resolve('current');

        expect(await first).toBe('current');
        expect(cache.peek()).toBe('current');
    });

    it('preserves the current cache after a failed mutation', async () => {
        const cache = createReadModelStateCache<string>();

        cache.commit('existing');

        await expect(
            cache.afterWrite(Promise.reject(new Error('Failed')))
        ).rejects.toThrow('Failed');

        expect(cache.peek()).toBe('existing');
    });

    it('does not propagate a superseded read failure', async () => {
        const cache = createReadModelStateCache<string>();
        const old = deferred<string>();

        const fetch = vi.fn()
            .mockReturnValueOnce(old.promise)
            .mockResolvedValueOnce('current');

        const first = cache.read(fetch);

        cache.invalidate();
        old.reject(new Error('Earlier request failed'));

        expect(await first).toBe('current');
        expect(cache.peek()).toBe('current');
        expect(fetch).toHaveBeenCalledTimes(2);
    });

    const cases = [
        {
            name: 'Learning',
            client: learningClient,
            mutate: () => learningClient.publish('version-1'),
        },
        {
            name: 'Training',
            client: trainingClient,
            mutate: () => trainingClient.transitionEnrollment(
                'enrollment-1', 'Confirmed'
            ),
        },
        {
            name: 'Succession',
            client: successionClient,
            mutate: () => successionClient.createPosition({}),
        },
        {
            name: 'Recognition',
            client: recognitionClient,
            mutate: () => recognitionClient.create({}),
        },
    ];

    it.each(cases)(
        '$name rejects a pre-mutation state response',
        async ({ client, mutate }) => {
            const old = deferred<ReturnType<typeof response>>();
            const fresh = deferred<ReturnType<typeof response>>();

            vi.mocked(axios.get)
                .mockReturnValueOnce(old.promise)
                .mockReturnValueOnce(fresh.promise);

            vi.mocked(axios.post)
                .mockResolvedValue(response({ version: 'current' }));

            const earlier = client.state();

            await mutate();

            const current = client.state();

            old.resolve(response({ version: 'outdated' }));

            await Promise.resolve();
            await Promise.resolve();

            const duplicate = client.state();

            expect(axios.get).toHaveBeenCalledTimes(2);

            fresh.resolve(response({ version: 'current' }));

            expect(await earlier).toEqual({ version: 'current' });
            expect(await current).toEqual({ version: 'current' });
            expect(await duplicate).toEqual({ version: 'current' });
            expect(client.peekState()).toEqual({ version: 'current' });
        },
    );
});
