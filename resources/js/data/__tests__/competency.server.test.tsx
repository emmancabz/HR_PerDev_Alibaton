import { act, renderHook, waitFor } from '@testing-library/react';
import { beforeEach, afterEach, describe, expect, it, vi } from 'vitest';
import axios from 'axios';
import { competencyChanges, useCompetencyServerStore, type CompetencyPayload } from '../competencyServerStore';
import { createCompetencyInitialState } from '../competency';
import { BASE_8_IDENTITIES, GENERATED_IDENTITIES, replaceSharedPersonnel } from '../personnel';

vi.mock('axios', () => ({ default: { get: vi.fn(), post: vi.fn(), isAxiosError: (error: { isAxiosError?: boolean }) => error.isAxiosError === true } }));
function payload(revision = 0): CompetencyPayload {
    const state = createCompetencyInitialState();
    state.recommendations[0].status = "Recommended";
    return { state, revision, personnel: [...BASE_8_IDENTITIES, ...GENERATED_IDENTITIES], permissions: { govern: true }, actor: { databaseId: 1, personnelKey: 'user-1', name: 'Mara Villanueva', role: 'admin' } };
}
beforeEach(() => { vi.useFakeTimers({ shouldAdvanceTime: true }); replaceSharedPersonnel([...BASE_8_IDENTITIES,...GENERATED_IDENTITIES]); vi.resetAllMocks(); });
afterEach(() => vi.useRealTimers());

describe('Persistent Competency client contract', () => {
    it('saves changed records to the server and does not persist authoritative localStorage', async () => {
        const initial = payload(2);
        vi.mocked(axios.get).mockResolvedValue({ data: initial });
        const saved = structuredClone(initial); saved.revision = 3; saved.state.recommendations[0].status = 'Reviewed';
        vi.mocked(axios.post).mockResolvedValue({ data: saved });
        const storage = vi.spyOn(Storage.prototype, 'setItem');
        const { result } = renderHook(() => useCompetencyServerStore(initial));
        act(() => result.current.setState(state => ({ ...state, recommendations: state.recommendations.map((r,i) => i ? r : {...r,status:'Reviewed'}) })));
        expect(result.current.saving).toBe(true);
        await act(async () => vi.advanceTimersByTimeAsync(400));
        await waitFor(() => expect(result.current.saving).toBe(false));
        expect(axios.post).toHaveBeenCalledWith('/competency/api/changes', expect.objectContaining({ revision: 2, changes: [expect.objectContaining({ collection: 'recommendations' })] }));
        expect(result.current.state.recommendations[0].status).toBe('Reviewed');
        expect(storage.mock.contexts).not.toContain(window.localStorage);

        expect(storage).toHaveBeenCalledWith(
            'pd:competency-state:v1:1',
            expect.any(String),
        );

        const cached = JSON.parse(
            window.sessionStorage.getItem(
                'pd:competency-state:v1:1'
            )!
        );

        expect(cached.payload.revision).toBe(3);
        expect(cached.payload.state.recommendations[0].status)
            .toBe('Reviewed');

        storage.mockRestore();
    });
    it('reloads committed server records after a conflict without silently overwriting them', async () => {
        const initial = payload(4); const other = payload(5); other.state.recommendations[0].title = 'Already changed by HR';
        vi.mocked(axios.post).mockRejectedValue({ isAxiosError: true, response: { status: 409, data: { message: 'Records changed in another session.' } } });
        vi.mocked(axios.get)
            .mockResolvedValueOnce({ data: initial })
            .mockResolvedValue({ data: other });
        const { result } = renderHook(() => useCompetencyServerStore(initial));
        act(() => result.current.setState(state => ({ ...state, recommendations: state.recommendations.map((r,i) => i ? r : {...r,status:'Reviewed'}) })));
        await act(async () => vi.advanceTimersByTimeAsync(400));
        await waitFor(() => expect(result.current.saving).toBe(false));
        expect(result.current.state.recommendations[0].title).toBe('Already changed by HR');
        expect(result.current.storageError).toContain('another session');
        expect(axios.post).toHaveBeenCalledTimes(1);
    });
    it('serializes edits made while the previous mutation is in flight', async () => {
        const initial = payload(10);
        vi.mocked(axios.get).mockResolvedValue({ data: initial });
        let finish!: (value: {data: CompetencyPayload}) => void;
        vi.mocked(axios.post).mockImplementationOnce(() => new Promise(resolve => { finish = resolve; }));
        const first = structuredClone(initial); first.revision = 11; first.state.recommendations[0].status = 'Reviewed';
        const second = structuredClone(first); second.revision = 12; second.state.recommendations[0].status = 'Reassessment Requested';
        vi.mocked(axios.post).mockResolvedValueOnce({ data: second });
        const { result } = renderHook(() => useCompetencyServerStore(initial));
        act(() => result.current.setState(s => ({...s,recommendations:s.recommendations.map((r,i)=>i?r:{...r,status:'Reviewed'})})));
        await act(async () => vi.advanceTimersByTimeAsync(400));
        act(() => result.current.setState(s => ({...s,recommendations:s.recommendations.map((r,i)=>i?r:{...r,status:'Reassessment Requested'})})));
        await act(async () => { finish({data:first}); });
        await waitFor(() => expect(result.current.saving).toBe(false));
        expect(vi.mocked(axios.post).mock.calls.map(call => (call[1] as {revision: number}).revision)).toEqual([10,11]);
        expect(result.current.state.recommendations[0].status).toBe('Reassessment Requested');
    });
    it('preserves queued edits when an earlier refresh finishes', async () => {
        const initial = payload(20);
        const saved = structuredClone(initial);
        saved.revision = 21;
        saved.state.recommendations[0].status = 'Reviewed';

        let finish!: (value: { data: CompetencyPayload }) => void;

        vi.mocked(axios.get).mockImplementationOnce(
            () => new Promise(resolve => { finish = resolve; })
        );

        vi.mocked(axios.post).mockResolvedValue({ data: saved });

        const { result } = renderHook(
            () => useCompetencyServerStore(initial)
        );

        act(() => result.current.setState(state => ({
            ...state,
            recommendations: state.recommendations.map(
                (r, i) => i ? r : { ...r, status: 'Reviewed' }
            )
        })));

        await act(async () => { finish({ data: initial }); });

        expect(result.current.state.recommendations[0].status)
            .toBe('Reviewed');

        await act(async () => vi.advanceTimersByTimeAsync(400));

        await waitFor(() => expect(result.current.saving).toBe(false));

        expect(axios.post).toHaveBeenCalledWith(
            '/competency/api/changes',
            expect.objectContaining({ revision: 20 })
        );
    });

    it('rejects an outdated refresh after a newer mutation commits', async () => {
        const initial = payload(30);
        const saved = structuredClone(initial);
        saved.revision = 31;
        saved.state.recommendations[0].status = 'Reviewed';

        let finish!: (value: { data: CompetencyPayload }) => void;

        vi.mocked(axios.get).mockImplementationOnce(
            () => new Promise(resolve => { finish = resolve; })
        );

        vi.mocked(axios.post).mockResolvedValue({ data: saved });

        const { result } = renderHook(
            () => useCompetencyServerStore(initial)
        );

        act(() => result.current.setState(state => ({
            ...state,
            recommendations: state.recommendations.map(
                (r, i) => i ? r : { ...r, status: 'Reviewed' }
            )
        })));

        await act(async () => vi.advanceTimersByTimeAsync(400));

        await waitFor(() => expect(result.current.saving).toBe(false));

        await act(async () => { finish({ data: initial }); });

        expect(result.current.state.recommendations[0].status)
            .toBe('Reviewed');

        expect(axios.post).toHaveBeenCalledTimes(1);
    });

    it('preserves failed edits separately from committed server records', async () => {
        const initial = payload(40);
        const authoritative = payload(41);
        authoritative.state.recommendations[0].title = 'Updated by another HR operator';

        vi.mocked(axios.get)
            .mockResolvedValueOnce({ data: initial })
            .mockResolvedValue({ data: authoritative });

        vi.mocked(axios.post).mockRejectedValue({
            isAxiosError: true,
            response: {
                status: 409,
                data: { message: 'Revision conflict.' },
            },
        });

        const { result } = renderHook(
            () => useCompetencyServerStore(initial)
        );

        act(() => result.current.setState(state => ({
            ...state,
            recommendations: state.recommendations.map(
                (r, i) => i ? r : { ...r, status: 'Reviewed' }
            ),
        })));

        await act(async () => vi.advanceTimersByTimeAsync(400));
        await waitFor(() => expect(result.current.saving).toBe(false));

        expect(result.current.state.recommendations[0].title)
            .toBe('Updated by another HR operator');

        expect(result.current.failedSaves).toHaveLength(1);

        expect(result.current.failedSaves[0]).toEqual(
            expect.objectContaining({
                baseRevision: 40,
                changes: expect.arrayContaining([
                    expect.objectContaining({
                        collection: 'recommendations',
                        record: expect.objectContaining({
                            status: 'Reviewed',
                        }),
                    }),
                ]),
            })
        );

        expect(axios.post).toHaveBeenCalledTimes(1);

        act(() => result.current.discardFailedSaves());

        expect(result.current.failedSaves).toHaveLength(0);
    });

    it('preserves additional edits queued during a failed save', async () => {
        const initial = payload(50);

        vi.mocked(axios.get).mockResolvedValue({ data: initial });

        let rejectSave!: (reason: unknown) => void;

        vi.mocked(axios.post).mockImplementationOnce(
            () => new Promise((_, reject) => {
                rejectSave = reject;
            })
        );

        const { result } = renderHook(
            () => useCompetencyServerStore(initial)
        );

        act(() => result.current.setState(state => ({
            ...state,
            recommendations: state.recommendations.map(
                (r, i) => i ? r : { ...r, status: 'Reviewed' }
            ),
        })));

        await act(async () => vi.advanceTimersByTimeAsync(400));

        act(() => result.current.setState(state => ({
            ...state,
            recommendations: state.recommendations.map(
                (r, i) => i ? r : { ...r, title: 'Additional unsaved edit' }
            ),
        })));

        await act(async () => {
            rejectSave(new Error('Network interrupted'));
        });

        await waitFor(() => expect(result.current.saving).toBe(false));

        expect(result.current.failedSaves).toHaveLength(1);

        expect(result.current.failedSaves[0].changes).toEqual(
            expect.arrayContaining([
                expect.objectContaining({
                    collection: 'recommendations',
                    record: expect.objectContaining({
                        status: 'Reviewed',
                        title: 'Additional unsaved edit',
                    }),
                }),
            ])
        );

        expect(result.current.state.recommendations[0].status)
            .toBe(initial.state.recommendations[0].status);

        await act(async () => vi.advanceTimersByTimeAsync(500));

        expect(axios.post).toHaveBeenCalledTimes(1);
    });

    it('does not send client-computed metrics, audit actors, or deleted collections as authority', () => {
        const initial = payload().state;
        const edited = {...initial,metrics:{activeValidatedGaps:999},auditLog:[],activities:[],assessments:[]};
        expect(competencyChanges(initial,edited)).toEqual([]);
    });
});
