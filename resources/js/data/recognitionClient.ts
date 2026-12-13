import axios, { type AxiosRequestConfig } from "axios";
import { createReadModelStateCache } from "./readModelStateCache";
import { normalizeRecognitionState, type RecognitionState } from "./recognition";

const responseData = (response: unknown): unknown => (response as { data?: { data?: unknown } })?.data?.data;
const cache = createReadModelStateCache<RecognitionState>();
const RECOGNITION_CACHE_MAX_AGE_MS = 30 * 60 * 1000;

const recognitionStorageKey = (actorId: number) => `pd:recognition-state:v2:${actorId}`;

const readPersistedRecognitionState = (actorId: number): RecognitionState | null => {
    if (typeof window === "undefined" || !Number.isFinite(actorId) || actorId < 1) return null;
    try {
        const raw = window.sessionStorage.getItem(recognitionStorageKey(actorId));
        if (!raw) return null;
        const parsed = JSON.parse(raw) as { savedAt?: number; state?: unknown };
        if (!parsed.savedAt || Date.now() - parsed.savedAt > RECOGNITION_CACHE_MAX_AGE_MS) {
            window.sessionStorage.removeItem(recognitionStorageKey(actorId));
            return null;
        }
        const state = normalizeRecognitionState(parsed.state);
        return Number(state.actor.id) === actorId ? state : null;
    } catch {
        window.sessionStorage.removeItem(recognitionStorageKey(actorId));
        return null;
    }
};

const rememberRecognitionState = (state: RecognitionState): RecognitionState => {
    if (typeof window !== "undefined" && Number(state.actor?.id) > 0) {
        try {
            window.sessionStorage.setItem(
                recognitionStorageKey(Number(state.actor.id)),
                JSON.stringify({ savedAt: Date.now(), state }),
            );
        } catch {}
    }
    return state;
};


function fetchRecognitionState(): Promise<RecognitionState> {
    return cache.read(() =>
        axios.get("/recognition/api/state", { timeout: 20_000 })
            .then(response => normalizeRecognitionState(responseData(response)))
    ).then(rememberRecognitionState);
}


function clearPersistedState(): void {
    if (typeof window === "undefined") return;

    try {
        const storage = window.sessionStorage;
        const keys = Object.keys(storage);

        for (const key of keys) {
            if (key.startsWith("pd:recognition-state:v2:")) {
                storage.removeItem(key);
            }
        }
    } catch {}
}

function afterWrite<T>(request: Promise<T>): Promise<T> {
    return cache.afterWrite(request).then(result => {
        clearPersistedState();
        return result;
    });
}

const post = (
    url: string,
    payload?: unknown,
    config?: AxiosRequestConfig,
) => afterWrite(axios.post(url, payload, config));

const put = (
    url: string,
    payload?: unknown,
    config?: AxiosRequestConfig,
) => afterWrite(axios.put(url, payload, config));

export const recognitionClient = {
    peekState: (actorId?: number) => {
        const current = cache.peek();

        if (current && (!actorId || Number(current.actor?.id) === actorId)) {
            return current;
        }

        return actorId
            ? readPersistedRecognitionState(actorId)
            : null;
    },
    state: fetchRecognitionState,
    create: (payload: unknown) => post("/recognition/api/records", payload),
    update: (id: string, payload: unknown) => put(`/recognition/api/records/${id}`, payload),
    submit: (id: string) => post(`/recognition/api/records/${id}/submit`),
    decide: (id: string, decision: "Recognized" | "Declined", reason?: string) => post(`/recognition/api/records/${id}/decision`, { decision, reason }),
    revoke: (id: string, reason: string) => post(`/recognition/api/records/${id}/revoke`, { reason }),
    createCategory: (payload: unknown) => post("/recognition/api/categories", payload),
    updateCategory: (id: string, payload: unknown) => put(`/recognition/api/categories/${id}`, payload),
};

export function recognitionError(error: unknown): string {
    const response = (error as { response?: { data?: { message?: string; errors?: Record<string, string[]> } } })?.response?.data;
    const first = response?.errors ? Object.values(response.errors).flat()[0] : null;
    return first || response?.message || (error instanceof Error ? error.message : "The Recognition request failed.");
}
