/**
 * Deduplicates current reads and prevents requests started
 * before a successful mutation from restoring stale state.
 */
export function createReadModelStateCache<T>() {
    let generation = 0;
    let cached: T | null = null;
    let inFlight: Promise<T> | null = null;

    function invalidate(): void {
        generation += 1;
        cached = null;
        inFlight = null;
    }

    function commit(state: T): T {
        invalidate();
        cached = state;
        return state;
    }

    function read(fetchState: () => Promise<T>): Promise<T> {
        if (inFlight) return inFlight;

        const startedAt = generation;

        const request: Promise<T> = fetchState()
            .then(
                (state) => {
                    if (startedAt !== generation) {
                        return read(fetchState);
                    }

                    cached = state;
                    return state;
                },
                (error: unknown) => {
                    if (startedAt !== generation) {
                        return read(fetchState);
                    }

                    throw error;
                },
            )
            .finally(() => {
                if (inFlight === request) {
                    inFlight = null;
                }
            });

        inFlight = request;
        return request;
    }

    async function afterWrite<R>(request: Promise<R>): Promise<R> {
        const response = await request;
        invalidate();
        return response;
    }

    return {
        peek: () => cached,
        read,
        commit,
        invalidate,
        afterWrite,
    };
}
