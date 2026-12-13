import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';
import axios from 'axios';
import { ShieldCheck, Save, Lock } from 'lucide-react';
import { useEffect, useState } from 'react';

type Role = 'super_admin' | 'admin' | 'hr' | 'user';

type PermissionResponse = {
    data: {
        permissions: Record<string, string>;
        roles: Role[];
        matrix: Record<Role, Record<string, boolean>>;
        protectedRoles: Role[];
    };
};

const roleLabels: Record<Role, string> = {
    super_admin: 'Super Admin',
    admin: 'Admin',
    hr: 'HR',
    user: 'User',
};

export default function SuperAdminRoles() {
    const [data, setData] = useState<PermissionResponse['data'] | null>(null);
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [selected, setSelected] = useState<{
        role: Role;
        permission: string;
        allowed: boolean;
    } | null>(null);
    const [reason, setReason] = useState('');
    const [message, setMessage] = useState('');
    const [error, setError] = useState('');

    useEffect(() => {
        let active = true;

        axios.get<PermissionResponse>('/super-admin/api/roles/permissions')
            .then(({ data: response }) => {
                if (active) setData(response.data);
            })
            .catch(() => {
                if (active) setError('Unable to load role permissions.');
            })
            .finally(() => {
                if (active) setLoading(false);
            });

        return () => { active = false; };
    }, []);

    async function savePermission() {
        if (!selected || reason.trim().length < 8 || saving) return;

        setSaving(true);
        setError('');
        setMessage('');

        try {
            const response = await axios.patch(
                '/super-admin/api/roles/permissions',
                {
                    role: selected.role,
                    permission: selected.permission,
                    allowed: selected.allowed,
                    reason: reason.trim(),
                }
            );

            setData(previous => previous
                ? { ...previous, matrix: response.data.data.matrix }
                : previous
            );

            setMessage('Permission updated successfully.');
            setSelected(null);
            setReason('');
        } catch {
            setError('Unable to save permission. Please try again.');
        } finally {
            setSaving(false);
        }
    }

    return (
        <AuthenticatedLayout>
            <Head title="Roles & Permissions" />

            <div className="app-page app-page-enter space-y-5">
                <section className="rounded-xl border border-slate-200 bg-white p-5 sm:p-6">
                    <div className="flex items-center gap-3">
                        <ShieldCheck className="h-7 w-7 text-amber-600" />
                        <div>
                            <h1 className="text-xl font-bold text-slate-900 sm:text-2xl">
                                Roles & Permissions
                            </h1>
                            <p className="mt-1 text-sm text-slate-500">
                                Manage read-only governance access by role.
                                Core role boundaries and operational approvals remain protected.
                            </p>
                        </div>
                    </div>

                    {message && (
                        <p role="status" className="mt-5 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-700">
                            {message}
                        </p>
                    )}

                    {error && (
                        <p role="alert" className="mt-5 rounded-lg bg-red-50 p-3 text-sm text-red-700">
                            {error}
                        </p>
                    )}

                    {loading ? (
                        <p className="mt-6 text-sm text-slate-500">
                            Loading permissions...
                        </p>
                    ) : data ? (
                        <div className="mt-6 overflow-x-auto">
                            <table className="min-w-full text-left text-sm">
                                <thead className="border-b bg-slate-50 text-xs uppercase text-slate-500">
                                    <tr>
                                        <th className="px-4 py-3">Capability</th>
                                        {data.roles.map(role => (
                                            <th key={role} className="px-4 py-3">
                                                {roleLabels[role]}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>

                                <tbody className="divide-y divide-slate-100">
                                    {Object.entries(data.permissions).map(([permission, label]) => (
                                        <tr key={permission}>
                                            <td className="px-4 py-4 font-semibold text-slate-900">
                                                {label}
                                            </td>

                                            {data.roles.map(role => {
                                                const allowed = data.matrix[role][permission];
                                                const protectedRole =
                                                    data.protectedRoles.includes(role) ||
                                                    permission !== 'view_module_overview';

                                                return (
                                                    <td key={role} className="px-4 py-4">
                                                        {protectedRole ? (
                                                            <span className="inline-flex items-center gap-1 text-slate-500">
                                                                <Lock className="h-3.5 w-3.5" />
                                                                {allowed ? 'Allowed' : 'Denied'}
                                                            </span>
                                                        ) : (
                                                            <select
                                                                aria-label={`${roleLabels[role]} - ${label}`}
                                                                value={
                                                                    selected?.role === role &&
                                                                    selected?.permission === permission
                                                                        ? (selected.allowed ? 'allow' : 'deny')
                                                                        : (allowed ? 'allow' : 'deny')
                                                                }
                                                                onChange={event => {
                                                                    setMessage('');
                                                                    setError('');
                                                                    setReason('');
                                                                    setSelected({
                                                                        role,
                                                                        permission,
                                                                        allowed: event.target.value === 'allow',
                                                                    });
                                                                }}
                                                                className="rounded-lg border-slate-300 text-sm focus:border-amber-500 focus:ring-amber-500"
                                                            >
                                                                <option value="deny">Denied</option>
                                                                <option value="allow">Allowed</option>
                                                            </select>
                                                        )}
                                                    </td>
                                                );
                                            })}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    ) : null}

                    <p className="mt-5 text-xs text-slate-500">
                        Changes are enforced by backend permission checks.
                        Super Admin permissions cannot be revoked.
                        Account management and module approval authority are not configurable here.
                    </p>
                </section>

                {selected && (
                    <section className="rounded-xl border border-slate-200 bg-white p-5 sm:p-6">
                        <h2 className="text-lg font-semibold text-slate-900">
                            Confirm Permission Change
                        </h2>

                        <p className="mt-2 text-sm text-slate-600">
                            {roleLabels[selected.role]} — {data?.permissions[selected.permission]}
                            {' → '}
                            <strong>{selected.allowed ? 'Allowed' : 'Denied'}</strong>
                        </p>

                        <label htmlFor="permission-reason" className="mt-4 block text-sm font-medium text-slate-700">
                            Reason for change
                        </label>

                        <textarea
                            id="permission-reason"
                            value={reason}
                            onChange={event => setReason(event.target.value)}
                            rows={3}
                            maxLength={1000}
                            placeholder="Explain why this access should change..."
                            className="mt-2 w-full rounded-lg border-slate-300 text-sm focus:border-amber-500 focus:ring-amber-500"
                        />

                        <div className="mt-4 flex flex-wrap gap-3">
                            <button
                                type="button"
                                onClick={savePermission}
                                disabled={saving || reason.trim().length < 8}
                                className="inline-flex items-center gap-2 rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
                            >
                                <Save className="h-4 w-4" />
                                {saving ? 'Saving...' : 'Save Permission'}
                            </button>

                            <button
                                type="button"
                                onClick={() => {
                                    setSelected(null);
                                    setReason('');
                                    setError('');
                                }}
                                disabled={saving}
                                className="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700"
                            >
                                Cancel
                            </button>
                        </div>
                    </section>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
