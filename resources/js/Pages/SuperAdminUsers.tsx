import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';
import axios from 'axios';
import { Plus, Search, ShieldCheck, Users, X } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

type Account = {
    id: number;
    name: string;
    email: string;
    role: string;
    position: string | null;
    department: string | null;
    employmentStatus: string | null;
    accessStatus: string;
    emailVerified: boolean;
    mfaEnabled: boolean;
    archived: boolean;
    createdAt: string | null;
};

const roleLabels: Record<string, string> = {
    super_admin: 'Super Admin',
    admin: 'Admin',
    hr: 'HR',
    user: 'User',
};

export default function SuperAdminUsers() {
    const [accounts, setAccounts] = useState<Account[]>([]);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [search, setSearch] = useState('');
    const [role, setRole] = useState('all');
    const [page, setPage] = useState(1);
    const [showCreate, setShowCreate] = useState(false);
    const [creating, setCreating] = useState(false);
    const [createError, setCreateError] = useState('');
    const [createSuccess, setCreateSuccess] = useState('');
    const [invitingId, setInvitingId] = useState<number | null>(null);
    const [inviteTarget, setInviteTarget] = useState<Account | null>(null);
    const [inviteError, setInviteError] = useState('');
    const [inviteSuccess, setInviteSuccess] = useState('');
    const [accessTarget, setAccessTarget] = useState<Account | null>(null);
    const [accessReason, setAccessReason] = useState('');
    const [savingAccess, setSavingAccess] = useState(false);
    const [accessError, setAccessError] = useState('');
    const [accessSuccess, setAccessSuccess] = useState('');
    const [roleTarget, setRoleTarget] = useState<Account | null>(null);
    const [roleForm, setRoleForm] = useState({ role: 'user', reason: '' });
    const [savingRole, setSavingRole] = useState(false);
    const [roleError, setRoleError] = useState('');
    const [roleSuccess, setRoleSuccess] = useState('');
    const [editTarget, setEditTarget] = useState<Account | null>(null);
    const [savingEdit, setSavingEdit] = useState(false);
    const [editError, setEditError] = useState('');
    const [editSuccess, setEditSuccess] = useState('');
    const [editForm, setEditForm] = useState({
        name: '',
        email: '',
        department: '',
        position: '',
    });
    const [form, setForm] = useState({
        name: '',
        email: '',
        role: 'user',
        department: '',
        position: '',
    });

    const refreshAccounts = async (
        failureMessage = 'Unable to refresh accounts. Please retry.',
    ) => {
        setLoading(true);
        setError('');

        try {
            const response = await axios.get('/super-admin/api/users', {
                headers: { Accept: 'application/json' },
            });

            setAccounts(response.data.data.users);
        } catch {
            setError(failureMessage);
        } finally {
            setLoading(false);
        }
    };

    const createUser = async (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (creating) return;

        setCreating(true);
        setCreateError('');

        try {
            await axios.post('/super-admin/api/users', form, {
                headers: { Accept: 'application/json' },
            });

            await refreshAccounts(
                'Operation completed, but the account list could not be refreshed. Retry loading before making another change.',
            );
            setCreateSuccess('Account created. Password setup is still required.');
            setShowCreate(false);
            setForm({
                name: '',
                email: '',
                role: 'user',
                department: '',
                position: '',
            });
        } catch (error) {
            if (axios.isAxiosError(error)) {
                const errors = error.response?.data?.errors;
                const firstError = errors
                    ? Object.values(errors).flat()[0]
                    : null;

                setCreateError(
                    typeof firstError === 'string'
                        ? firstError
                        : 'Unable to create account. Please try again.',
                );
            } else {
                setCreateError('Unable to create account. Please try again.');
            }
        } finally {
            setCreating(false);
        }
    };

    const openAccessChange = (account: Account) => {
        setAccessError('');
        setAccessSuccess('');
        setAccessReason('');
        setAccessTarget(account);
    };

    const saveAccessChange = async (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!accessTarget || savingAccess) return;

        const target = accessTarget;
        const nextStatus = target.accessStatus === 'Active' ? 'Inactive' : 'Active';

        setSavingAccess(true);
        setAccessError('');

        try {
            await axios.patch(
                `/super-admin/api/users/${target.id}/access`,
                { status: nextStatus, reason: accessReason },
                { headers: { Accept: 'application/json' } },
            );

            await refreshAccounts(
                'Operation completed, but the account list could not be refreshed. Retry loading before making another change.',
            );
            setAccessSuccess(
                `P&D access for ${target.name} ${nextStatus === 'Active' ? 'restored' : 'deactivated'} successfully. Employment status is unchanged.`,
            );
            setAccessTarget(null);
            setAccessReason('');
        } catch (error) {
            const errors = axios.isAxiosError(error)
                ? error.response?.data?.errors
                : null;
            const firstError = errors
                ? Object.values(errors).flat()[0]
                : null;

            setAccessError(
                typeof firstError === 'string'
                    ? firstError
                    : 'Unable to update account access. Please try again.',
            );
        } finally {
            setSavingAccess(false);
        }
    };

    const openRoleChange = (account: Account) => {
        setRoleError('');
        setRoleSuccess('');
        setRoleTarget(account);
        setRoleForm({ role: account.role, reason: '' });
    };

    const saveRoleChange = async (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!roleTarget || savingRole) return;

        setSavingRole(true);
        setRoleError('');

        try {
            await axios.patch(
                `/super-admin/api/users/${roleTarget.id}/role`,
                roleForm,
                { headers: { Accept: 'application/json' } },
            );

            await refreshAccounts(
                'Operation completed, but the account list could not be refreshed. Retry loading before making another change.',
            );
            setRoleSuccess('Role request processed successfully.');
            setRoleTarget(null);
        } catch (error) {
            const errors = axios.isAxiosError(error)
                ? error.response?.data?.errors
                : null;
            const firstError = errors
                ? Object.values(errors).flat()[0]
                : null;

            setRoleError(
                typeof firstError === 'string'
                    ? firstError
                    : 'Unable to change role. Please verify workforce authorization.',
            );
        } finally {
            setSavingRole(false);
        }
    };

    const openEdit = (account: Account) => {
        setEditError('');
        setEditSuccess('');
        setEditTarget(account);
        setEditForm({
            name: account.name,
            email: account.email,
            department: account.department ?? '',
            position: account.position ?? '',
        });
    };

    const saveEdit = async (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!editTarget || savingEdit) return;

        setSavingEdit(true);
        setEditError('');

        try {
            await axios.patch(
                `/super-admin/api/users/${editTarget.id}`,
                editForm,
                { headers: { Accept: 'application/json' } },
            );

            await refreshAccounts(
                'Operation completed, but the account list could not be refreshed. Retry loading before making another change.',
            );
            setEditSuccess('Account details updated successfully.');
            setEditTarget(null);
        } catch (error) {
            const errors = axios.isAxiosError(error)
                ? error.response?.data?.errors
                : null;
            const firstError = errors
                ? Object.values(errors).flat()[0]
                : null;

            setEditError(
                typeof firstError === 'string'
                    ? firstError
                    : 'Unable to update account. Please try again.',
            );
        } finally {
            setSavingEdit(false);
        }
    };

    const sendInvitation = async () => {
        if (!inviteTarget || invitingId !== null) return;

        const target = inviteTarget;
        setInvitingId(target.id);
        setInviteError('');
        setInviteSuccess('');

        try {
            await axios.post(
                `/super-admin/api/users/${target.id}/setup-invitation`,
                {},
                { headers: { Accept: 'application/json' } },
            );

            setInviteSuccess(
                `Setup invitation accepted for ${target.email}. Email delivery is not yet independently verified.`,
            );
            setInviteTarget(null);
        } catch (error) {
            const errors = axios.isAxiosError(error)
                ? error.response?.data?.errors
                : null;
            const firstError = errors
                ? Object.values(errors).flat()[0]
                : null;

            setInviteError(
                typeof firstError === 'string'
                    ? firstError
                    : 'Unable to send invitation. Please try again.',
            );
        } finally {
            setInvitingId(null);
        }
    };

    useEffect(() => {
        let active = true;

        axios.get('/super-admin/api/users', {
            headers: { Accept: 'application/json' },
        })
            .then(({ data }) => {
                if (active) {
                    setAccounts(data.data.users);
                }
            })
            .catch(() => {
                if (active) {
                    setError('Unable to load accounts. Please try again.');
                }
            })
            .finally(() => {
                if (active) setLoading(false);
            });

        return () => { active = false; };
    }, []);

    const filtered = useMemo(() => {
        const query = search.trim().toLowerCase();

        return accounts.filter((account) => {
            const matchesRole = role === 'all' || account.role === role;
            const matchesSearch = !query || [
                account.name,
                account.email,
                account.department ?? '',
                account.position ?? '',
            ].some((value) => value.toLowerCase().includes(query));

            return matchesRole && matchesSearch;
        });
    }, [accounts, search, role]);

    const pageSize = 15;
    const totalPages = Math.max(1, Math.ceil(filtered.length / pageSize));
    const currentPage = Math.min(page, totalPages);

    const visibleAccounts = filtered.slice(
        (currentPage - 1) * pageSize,
        currentPage * pageSize,
    );

    return (
        <AuthenticatedLayout
            header={
                <div className="min-w-0">
                    <div className="flex items-center gap-2">
                        <Users className="h-4 w-4 text-amber-500" />
                        <h1 className="text-lg font-bold text-slate-900">
                            User Management
                        </h1>
                    </div>
                    <p className="mt-0.5 text-xs text-slate-500">
                        System accounts and access oversight
                    </p>
                </div>
            }
        >
            <Head title="Super Admin - User Management" />

            <div className="app-page app-page-enter space-y-5">
                <section className="rounded-xl border border-slate-200 bg-white p-5">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 className="text-base font-bold text-slate-900">
                                System Accounts
                            </h2>
                            <p className="mt-1 text-sm text-slate-500">
                                {loading ? 'Loading accounts...' : `${filtered.length} of ${accounts.length} accounts`}
                            </p>
                        </div>
                        <button
                            type="button"
                            disabled={loading || Boolean(error)}
                            onClick={() => {
                                setCreateError('');
                                setCreateSuccess('');
                                setShowCreate(true);
                            }}
                            className="inline-flex items-center gap-2 rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800"
                        >
                            <Plus className="h-4 w-4" />
                            Create User
                        </button>
                    </div>

                    {createSuccess && (
                        <p role="status" className="mt-4 text-sm text-green-700">
                            {createSuccess}
                        </p>
                    )}

                    {showCreate && (
                        <div
                            className="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/60 p-4"
                            onMouseDown={(event) => {
                                if (event.target === event.currentTarget && !creating) {
                                    setShowCreate(false);
                                }
                            }}
                        >
                        <form onSubmit={createUser} className="w-full max-w-xl max-h-[calc(100dvh-2rem)] overflow-y-auto rounded-xl bg-white p-5 shadow-xl sm:p-6" role="dialog" aria-modal="true" aria-labelledby="create-user-title">
                            <div className="mb-4 flex items-center justify-between">
                                <h3 id="create-user-title" className="text-lg font-bold text-slate-900">Create User</h3>
                                <button
                                    type="button"
                                    onClick={() => setShowCreate(false)}
                                    disabled={creating}
                                    aria-label="Close create user form"
                                    className="rounded-lg p-1 text-slate-500 hover:bg-slate-200"
                                >
                                    <X className="h-4 w-4" />
                                </button>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <label className="text-sm font-medium text-slate-700">
                                    Full Name
                                    <input
                                        required
                                        maxLength={255}
                                        value={form.name}
                                        onChange={(event) => setForm({ ...form, name: event.target.value })}
                                        className="mt-1 block w-full rounded-lg border-slate-200 text-sm"
                                    />
                                </label>

                                <label className="text-sm font-medium text-slate-700">
                                    Email Address
                                    <input
                                        required
                                        type="email"
                                        maxLength={255}
                                        value={form.email}
                                        onChange={(event) => setForm({ ...form, email: event.target.value })}
                                        className="mt-1 block w-full rounded-lg border-slate-200 text-sm"
                                    />
                                </label>

                                <label className="text-sm font-medium text-slate-700">
                                    Role
                                    <select
                                        value={form.role}
                                        onChange={(event) => setForm({ ...form, role: event.target.value })}
                                        className="mt-1 block w-full rounded-lg border-slate-200 text-sm"
                                    >
                                        <option value="user">User</option>
                                        <option value="hr">HR</option>
                                        <option value="admin">Admin</option>
                                    </select>
                                </label>

                                <label className="text-sm font-medium text-slate-700">
                                    Department
                                    <input
                                        maxLength={255}
                                        value={form.department}
                                        onChange={(event) => setForm({ ...form, department: event.target.value })}
                                        className="mt-1 block w-full rounded-lg border-slate-200 text-sm"
                                    />
                                </label>

                                <label className="text-sm font-medium text-slate-700 sm:col-span-2">
                                    Position
                                    <input
                                        maxLength={255}
                                        value={form.position}
                                        onChange={(event) => setForm({ ...form, position: event.target.value })}
                                        className="mt-1 block w-full rounded-lg border-slate-200 text-sm"
                                    />
                                </label>
                            </div>

                            {createError && (
                                <p role="alert" className="mt-4 text-sm text-red-600">
                                    {createError}
                                </p>
                            )}

                            <div className="mt-5 flex justify-end gap-2">
                                <button
                                    type="button"
                                    disabled={creating}
                                    onClick={() => setShowCreate(false)}
                                    className="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    disabled={creating}
                                    className="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
                                >
                                    {creating ? 'Creating...' : 'Create Account'}
                                </button>
                            </div>
                        </form>
                        </div>
                    )}

                    <div className="mt-5 flex flex-wrap gap-3">
                        <label className="relative min-w-[220px] flex-1">
                            <Search className="absolute left-3 top-3 h-4 w-4 text-slate-400" />
                            <input
                                type="search"
                                value={search}
                                onChange={(event) => {
                                    setSearch(event.target.value);
                                    setPage(1);
                                }}
                                placeholder="Search accounts..."
                                aria-label="Search accounts"
                                className="w-full rounded-lg border-slate-200 pl-9 text-sm"
                            />
                        </label>

                        <select
                            value={role}
                            onChange={(event) => {
                                setRole(event.target.value);
                                setPage(1);
                            }}
                            aria-label="Filter by role"
                            className="rounded-lg border-slate-200 text-sm"
                        >
                            <option value="all">All roles</option>
                            <option value="super_admin">Super Admin</option>
                            <option value="admin">Admin</option>
                            <option value="hr">HR</option>
                            <option value="user">User</option>
                        </select>
                    </div>

                    {error && (
                        <div className="mt-4 space-y-2">
                            <p role="alert" className="text-sm text-red-600">
                                {error}
                            </p>
                            <button
                                type="button"
                                disabled={loading}
                                onClick={() => void refreshAccounts()}
                                className="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium"
                            >
                                Retry loading accounts
                            </button>
                        </div>
                    )}

                    {accessSuccess && (
                        <p role="status" className="mt-4 text-sm text-green-700">
                            {accessSuccess}
                        </p>
                    )}

                    {accessTarget && (
                        <div className="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/60 p-4">
                            <form
                                onSubmit={saveAccessChange}
                                role="dialog"
                                aria-modal="true"
                                aria-labelledby="change-access-title"
                                className="w-full max-w-md max-h-[calc(100dvh-2rem)] overflow-y-auto rounded-xl bg-white p-5 shadow-xl sm:p-6"
                            >
                                <div className="mb-4 flex items-center justify-between">
                                    <h3 id="change-access-title" className="text-lg font-bold text-slate-900">
                                        {accessTarget.accessStatus === 'Active' ? 'Deactivate User' : 'Reactivate User'}
                                    </h3>
                                    <button
                                        type="button"
                                        disabled={savingAccess}
                                        onClick={() => setAccessTarget(null)}
                                        aria-label="Close access change form"
                                        className="rounded-lg p-1 text-slate-500 hover:bg-slate-200"
                                    >
                                        <X className="h-4 w-4" />
                                    </button>
                                </div>

                                <p className="text-sm text-slate-600">
                                    Account: <strong>{accessTarget.name}</strong>
                                </p>

                                <p className="mt-2 text-sm text-slate-600">
                                    {accessTarget.accessStatus === 'Active'
                                        ? 'This will revoke active sessions and block account access.'
                                        : 'This will restore P&D access if the account meets other eligibility requirements.'}
                                </p>

                                <label className="mt-4 block text-sm font-medium text-slate-700">
                                    Reason for Access Change
                                    <textarea
                                        required
                                        minLength={8}
                                        maxLength={1000}
                                        rows={3}
                                        value={accessReason}
                                        onChange={(event) => setAccessReason(event.target.value)}
                                        placeholder="Explain why this access change is authorized..."
                                        className="mt-1 block w-full rounded-lg border-slate-200 text-sm"
                                    />
                                </label>

                                {accessError && (
                                    <p role="alert" className="mt-4 text-sm text-red-600">
                                        {accessError}
                                    </p>
                                )}

                                <div className="mt-5 flex justify-end gap-2">
                                    <button
                                        type="button"
                                        disabled={savingAccess}
                                        onClick={() => setAccessTarget(null)}
                                        className="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700"
                                    >
                                        Cancel
                                    </button>
                                    <button
                                        type="submit"
                                        disabled={savingAccess}
                                        className="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
                                    >
                                        {savingAccess
                                            ? 'Processing...'
                                            : accessTarget.accessStatus === 'Active'
                                              ? 'Confirm Deactivation'
                                              : 'Confirm Reactivation'}
                                    </button>
                                </div>
                            </form>
                        </div>
                    )}

                    {roleSuccess && (
                        <p role="status" className="mt-4 text-sm text-green-700">
                            {roleSuccess}
                        </p>
                    )}

                    {roleTarget && (
                        <div className="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/60 p-4">
                            <form
                                onSubmit={saveRoleChange}
                                role="dialog"
                                aria-modal="true"
                                aria-labelledby="change-role-title"
                                className="w-full max-w-md max-h-[calc(100dvh-2rem)] overflow-y-auto rounded-xl bg-white p-5 shadow-xl sm:p-6"
                            >
                                <div className="mb-4 flex items-center justify-between">
                                    <h3 id="change-role-title" className="text-lg font-bold text-slate-900">
                                        Change Role
                                    </h3>
                                    <button
                                        type="button"
                                        disabled={savingRole}
                                        onClick={() => setRoleTarget(null)}
                                        aria-label="Close change role form"
                                        className="rounded-lg p-1 text-slate-500 hover:bg-slate-200"
                                    >
                                        <X className="h-4 w-4" />
                                    </button>
                                </div>

                                <p className="mb-4 text-sm text-slate-600">
                                    Account: <strong>{roleTarget.name}</strong>
                                </p>

                                <p className="mb-4 text-xs text-amber-700">
                                    Role changes must match the authorized canonical workforce record.
                                </p>

                                <label className="block text-sm font-medium text-slate-700">
                                    New Role
                                    <select
                                        required
                                        value={roleForm.role}
                                        onChange={(event) => setRoleForm({ ...roleForm, role: event.target.value })}
                                        className="mt-1 block w-full rounded-lg border-slate-200 text-sm"
                                    >
                                        <option value="user">User</option>
                                        <option value="hr">HR</option>
                                        <option value="admin">Admin</option>
                                    </select>
                                </label>

                                <label className="mt-4 block text-sm font-medium text-slate-700">
                                    Reason for Change
                                    <textarea
                                        required
                                        minLength={8}
                                        maxLength={1000}
                                        rows={3}
                                        value={roleForm.reason}
                                        onChange={(event) => setRoleForm({ ...roleForm, reason: event.target.value })}
                                        placeholder="Explain the authorized role change..."
                                        className="mt-1 block w-full rounded-lg border-slate-200 text-sm"
                                    />
                                </label>

                                {roleError && (
                                    <p role="alert" className="mt-4 text-sm text-red-600">
                                        {roleError}
                                    </p>
                                )}

                                <div className="mt-5 flex justify-end gap-2">
                                    <button
                                        type="button"
                                        disabled={savingRole}
                                        onClick={() => setRoleTarget(null)}
                                        className="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700"
                                    >
                                        Cancel
                                    </button>
                                    <button
                                        type="submit"
                                        disabled={savingRole}
                                        className="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
                                    >
                                        {savingRole ? 'Saving...' : 'Confirm Role Change'}
                                    </button>
                                </div>
                            </form>
                        </div>
                    )}

                    {editSuccess && (
                        <p role="status" className="mt-4 text-sm text-green-700">
                            {editSuccess}
                        </p>
                    )}

                    {editTarget && (
                        <div className="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/60 p-4">
                            <form
                                onSubmit={saveEdit}
                                role="dialog"
                                aria-modal="true"
                                aria-labelledby="edit-user-title"
                                className="w-full max-w-xl max-h-[calc(100dvh-2rem)] overflow-y-auto rounded-xl bg-white p-5 shadow-xl sm:p-6"
                            >
                                <div className="mb-4 flex items-center justify-between">
                                    <h3 id="edit-user-title" className="text-lg font-bold text-slate-900">
                                        Edit User
                                    </h3>
                                    <button
                                        type="button"
                                        disabled={savingEdit}
                                        onClick={() => setEditTarget(null)}
                                        aria-label="Close edit user form"
                                        className="rounded-lg p-1 text-slate-500 hover:bg-slate-200"
                                    >
                                        <X className="h-4 w-4" />
                                    </button>
                                </div>

                                <p className="mb-4 text-xs text-slate-500">
                                    Role and password are managed separately.
                                </p>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <label className="text-sm font-medium text-slate-700">
                                        Full Name
                                        <input
                                            required
                                            maxLength={255}
                                            value={editForm.name}
                                            onChange={(event) => setEditForm({ ...editForm, name: event.target.value })}
                                            className="mt-1 block w-full rounded-lg border-slate-200 text-sm"
                                        />
                                    </label>
                                    <label className="text-sm font-medium text-slate-700">
                                        Email Address
                                        <input
                                            required
                                            type="email"
                                            maxLength={255}
                                            value={editForm.email}
                                            onChange={(event) => setEditForm({ ...editForm, email: event.target.value })}
                                            className="mt-1 block w-full rounded-lg border-slate-200 text-sm"
                                        />
                                    </label>
                                    <label className="text-sm font-medium text-slate-700">
                                        Department
                                        <input
                                            maxLength={255}
                                            value={editForm.department}
                                            onChange={(event) => setEditForm({ ...editForm, department: event.target.value })}
                                            className="mt-1 block w-full rounded-lg border-slate-200 text-sm"
                                        />
                                    </label>
                                    <label className="text-sm font-medium text-slate-700">
                                        Position
                                        <input
                                            maxLength={255}
                                            value={editForm.position}
                                            onChange={(event) => setEditForm({ ...editForm, position: event.target.value })}
                                            className="mt-1 block w-full rounded-lg border-slate-200 text-sm"
                                        />
                                    </label>
                                </div>

                                {editError && (
                                    <p role="alert" className="mt-4 text-sm text-red-600">
                                        {editError}
                                    </p>
                                )}

                                <div className="mt-5 flex justify-end gap-2">
                                    <button
                                        type="button"
                                        disabled={savingEdit}
                                        onClick={() => setEditTarget(null)}
                                        className="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700"
                                    >
                                        Cancel
                                    </button>
                                    <button
                                        type="submit"
                                        disabled={savingEdit}
                                        className="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
                                    >
                                        {savingEdit ? 'Saving...' : 'Save Changes'}
                                    </button>
                                </div>
                            </form>
                        </div>
                    )}

                    {inviteSuccess && (
                        <p role="status" className="mt-4 text-sm text-green-700">
                            {inviteSuccess}
                        </p>
                    )}

                    {inviteTarget && (
                        <div className="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/60 p-4">
                            <div
                                role="dialog"
                                aria-modal="true"
                                aria-labelledby="invite-title"
                                className="w-full max-w-md max-h-[calc(100dvh-2rem)] overflow-y-auto rounded-xl bg-white p-5 shadow-xl sm:p-6"
                            >
                                <h3 id="invite-title" className="text-lg font-bold text-slate-900">
                                    Send Setup Invitation
                                </h3>
                                <p className="mt-3 text-sm text-slate-600">
                                    Send a password setup link to{' '}
                                    <strong>{inviteTarget.email}</strong>?
                                </p>
                                <p className="mt-2 text-xs text-slate-500">
                                    The link expires in 60 minutes.
                                </p>
                                {inviteError && (
                                    <p role="alert" className="mt-3 text-sm text-red-600">
                                        {inviteError}
                                    </p>
                                )}
                                <div className="mt-5 flex justify-end gap-2">
                                    <button
                                        type="button"
                                        disabled={invitingId !== null}
                                        onClick={() => {
                                            setInviteTarget(null);
                                            setInviteError('');
                                        }}
                                        className="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700"
                                    >
                                        Cancel
                                    </button>
                                    <button
                                        type="button"
                                        disabled={invitingId !== null}
                                        onClick={sendInvitation}
                                        className="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
                                    >
                                        {invitingId !== null ? 'Sending...' : 'Send Invitation'}
                                    </button>
                                </div>
                            </div>
                        </div>
                    )}

                    <div className="mt-5 overflow-x-auto">
                        <table className="min-w-full text-left text-sm">
                            <thead className="border-b bg-slate-50 text-xs uppercase text-slate-500">
                                <tr>
                                    <th className="px-4 py-3">Account</th>
                                    <th className="px-4 py-3">Role</th>
                                    <th className="px-4 py-3">Department</th>
                                    <th className="px-4 py-3">Access</th>
                                    <th className="px-4 py-3">MFA</th>
                                    <th className="px-4 py-3">Actions</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {visibleAccounts.map((account) => (
                                    <tr key={account.id}>
                                        <td className="px-4 py-3">
                                            <p className="font-semibold text-slate-900">{account.name}</p>
                                            <p className="text-xs text-slate-500">{account.email}</p>
                                        </td>
                                        <td className="px-4 py-3">
                                            {roleLabels[account.role] ?? account.role}
                                        </td>
                                        <td className="px-4 py-3">
                                            {account.department || '—'}
                                        </td>
                                        <td className="px-4 py-3">
                                            {account.archived ? 'Archived' : account.accessStatus}
                                        </td>
                                        <td className="px-4 py-3">
                                            {account.mfaEnabled ? 'Enabled' : 'Not enabled'}
                                        </td>
                                        <td className="px-4 py-3">
                                            {account.role !== 'super_admin'
                                                && !account.archived
                                                && (
                                                    <button
                                                        type="button"
                                                        disabled={loading || Boolean(error)}
                                                    onClick={() => openEdit(account)}
                                                        className="mr-2 whitespace-nowrap rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                                                    >
                                                        Edit
                                                    </button>
                                                )}
                                            {account.role !== 'super_admin' && !account.archived && (
                                                <button
                                                    type="button"
                                                    disabled={loading || Boolean(error)}
                                                    onClick={() => openAccessChange(account)}
                                                    className="mr-2 whitespace-nowrap rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                                                >
                                                    {account.accessStatus === 'Active' ? 'Deactivate' : 'Reactivate'}
                                                </button>
                                            )}
                                            {account.role !== 'super_admin' && !account.archived && (
                                                <button
                                                    type="button"
                                                    disabled={loading || Boolean(error)}
                                                    onClick={() => openRoleChange(account)}
                                                    className="mr-2 whitespace-nowrap rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                                                >
                                                    Change Role
                                                </button>
                                            )}
                                            {account.role !== 'super_admin'
                                                && !account.archived
                                                && account.employmentStatus !== 'Inactive'
                                                && !['Inactive', 'Suspended'].includes(account.accessStatus) ? (
                                                <button
                                                    type="button"
                                                    disabled={loading || Boolean(error)}
                                                    onClick={() => {
                                                        setInviteError('');
                                                        setInviteSuccess('');
                                                        setInviteTarget(account);
                                                    }}
                                                    className="whitespace-nowrap rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                                                >
                                                    Send Invitation
                                                </button>
                                            ) : (
                                                <span className="text-xs text-slate-400">—</span>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                                {!loading && !error && filtered.length === 0 && (
                                    <tr>
                                        <td colSpan={6} className="px-4 py-8 text-center text-slate-500">
                                            No matching accounts.
                                        </td>
                                    </tr>
                                )}
                                {loading && (
                                    <tr>
                                        <td colSpan={6} className="px-4 py-8 text-center text-slate-500">
                                            Loading account directory...
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    <div className="mt-4 flex flex-wrap items-center justify-between gap-3">
                        <span className="text-sm text-slate-500">
                            Page {currentPage} of {totalPages}
                            {' · '}{filtered.length} matching accounts
                        </span>

                        <div className="flex gap-2">
                            <button
                                type="button"
                                disabled={loading || currentPage <= 1}
                                onClick={() => setPage(currentPage - 1)}
                                className="rounded-lg border px-3 py-2 text-sm disabled:opacity-40"
                            >
                                Previous
                            </button>
                            <button
                                type="button"
                                disabled={loading || currentPage >= totalPages}
                                onClick={() => setPage(currentPage + 1)}
                                className="rounded-lg border px-3 py-2 text-sm disabled:opacity-40"
                            >
                                Next
                            </button>
                        </div>
                    </div>
                </section>
            </div>
        </AuthenticatedLayout>
    );
}
