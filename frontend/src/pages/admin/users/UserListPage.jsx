import { ResponsiveTable } from '@/components/ui/ResponsiveTable';
import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { IconActionButton } from '@/components/ui/IconActionButton';
import { IconActionLink } from '@/components/ui/IconActionLink';
import { Select } from '@/components/ui/Select';
import { Alert } from '@/components/ui/Alert';
import { Badge } from '@/components/ui/Badge';
import { Modal } from '@/components/ui/Modal';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Pagination } from '@/components/ui/Pagination';
import { TrashToggle, DeletedBadge } from '@/components/ui/TrashToggle';
import { AdminRecordFilters } from '@/components/ui/AdminRecordFilters';
import { LoadingState, ErrorState, EmptyState } from '@/components/ui/States';
import { userApi } from '@/services/api/admin/userApi';
import { publicApi } from '@/services/api/publicApi';
import { fieldError } from '@/services/api/client';
import { queryKeys } from '@/services/api/queryClient';
import { ROLE_LABELS, ROLES } from '@/constants';
import { useAuth } from '@/hooks/useAuth';
import { showFeedback } from '@/utils/feedback';

const ROLE_OPTIONS = ['', ROLES.CLIENT, ROLES.PROVIDER, ROLES.ADMIN, ROLES.SUPER_ADMIN];
const VIOLATION_BASES = [
  ['booking_record', 'Booking record'], ['user_report', 'User report'], ['chat_violation', 'Chat violation'],
  ['verification_record', 'Verification record'], ['account_review', 'Account review'], ['other', 'Others'],
];
const VIOLATION_REASONS = [
  ['misconduct', 'Misconduct'], ['misrepresentation', 'Misrepresentation'], ['service_issue', 'Service issue'],
  ['payment_issue', 'Payment issue'], ['policy_breach', 'Policy breach'], ['other', 'Others'],
];
const STATUS_OPTIONS = ['', 'active', 'suspended', 'terminated'];

const EMPTY_FORM = {
  first_name: '',
  last_name: '',
  email: '',
  phone: '',
  role: 'client',
  barangay_id: '',
  password: '',
};

function formFromUser(user) {
  return {
    first_name: user.first_name ?? '',
    last_name: user.last_name ?? '',
    email: user.email ?? '',
    phone: user.phone ?? '',
    role: user.role,
    barangay_id: user.barangay_id ?? '',
    password: '',
  };
}

export default function UserListPage() {
  const queryClient = useQueryClient();
  const { user: me } = useAuth();
  const isSuperAdmin = me?.role === ROLES.SUPER_ADMIN;
  const [filters, setFilters] = useState({ role: '', status: '', search: '', trashed: '' });
  const [recordFilters, setRecordFilters] = useState({ sort: 'newest', start_date: '', end_date: '' });
  const [page, setPage] = useState(1);
  const [notice, setNotice] = useState(null);
  const [editor, setEditor] = useState(null); // { mode: 'create' } | { mode: 'edit', user }
  const [pendingDelete, setPendingDelete] = useState(null);
  const [pendingPermanentDelete, setPendingPermanentDelete] = useState(null);
  const [deleteConfirmation, setDeleteConfirmation] = useState('');
  const [pendingAccountAction, setPendingAccountAction] = useState(null);
  const [accountReason, setAccountReason] = useState('');
  const [accountBasis, setAccountBasis] = useState('');
  const [reasonCategory, setReasonCategory] = useState('');
  const [suspensionDays, setSuspensionDays] = useState('1');
  const [accountActionBusy, setAccountActionBusy] = useState(false);
  const [accountActionError, setAccountActionError] = useState(null);

  const params = { ...Object.fromEntries(Object.entries({ ...filters, ...recordFilters }).filter(([, v]) => v)), page };
  const inTrash = filters.trashed === 'only';

  const { data, isPending, isError, error, refetch } = useQuery({
    queryKey: queryKeys.admin.users(params),
    queryFn: () => userApi.list(params),
  });

  const { data: barangays = [] } = useQuery({
    queryKey: queryKeys.public.barangays,
    queryFn: publicApi.listBarangays,
  });

  const users = data?.items ?? [];

  const updateFilter = (patch) => {
    setFilters({ ...filters, ...patch });
    setPage(1);
  };

  const invalidate = () => queryClient.invalidateQueries({ queryKey: ['admin', 'users'] });

  const act = async (fn, successMessage, fallback) => {
    setNotice(null);
    try {
      await fn();
      await invalidate();
      setNotice(null);
      showFeedback('success', 'Done', successMessage);
    } catch (err) {
      setNotice({ tone: 'error', message: err?.message ?? fallback });
    }
  };

  const submitAccountAction = async () => {
    if (!pendingAccountAction) return;
    const { user, kind } = pendingAccountAction;
    const payload = { reason: accountReason.trim(), basis: accountBasis, reason_category: reasonCategory };
    if (payload.reason.length < 5 || (kind !== 'restore' && (!accountBasis || !reasonCategory))) {
      setAccountActionError('Complete the reason and any required selections. Enter at least five characters.');
      return;
    }
    setAccountActionBusy(true);
    setAccountActionError(null);
    try {
      if (kind === 'suspend') {
        await userApi.suspend(user.id, { ...payload, days: Number(suspensionDays) });
      } else if (kind === 'terminate') {
        await userApi.terminate(user.id, payload);
      } else if (kind === 'flag') {
        await userApi.flag(user.id, payload);
      } else {
        await userApi.restoreTerminated(user.id, accountReason);
      }
      await invalidate();
      await queryClient.invalidateQueries({ queryKey: ['admin', 'audit-logs'] });
      setPendingAccountAction(null);
      setAccountReason('');
      setAccountBasis('');
      setReasonCategory('');
      setSuspensionDays('1');
      setNotice({ tone: 'success', message: `Account ${kind === 'restore' ? 'restored' : kind === 'suspend' ? 'suspended' : kind === 'flag' ? 'flagged' : 'terminated'}.` });
    } catch (error) {
      const message = fieldError(error, 'reason') ?? fieldError(error, 'basis') ?? fieldError(error, 'reason_category') ?? error?.message ?? 'Could not update this account.';
      setAccountActionError(message);
      showFeedback('error', 'Account update failed', message);
    } finally {
      setAccountActionBusy(false);
    }
  };

  const deleteMutation = useMutation({
    mutationFn: (id) => userApi.remove(id),
    onSuccess: async () => {
      await invalidate();
      setPendingDelete(null);
      setNotice({ tone: 'success', message: 'User moved to trash. You can restore it from the Trash view.' });
    },
  });

  const permanentDeleteMutation = useMutation({
    mutationFn: ({ id, confirmation }) => userApi.permanentRemove(id, confirmation),
    onSuccess: async () => {
      await invalidate();
      setPendingPermanentDelete(null);
      setDeleteConfirmation('');
      setNotice({ tone: 'success', message: 'User permanently deleted. The email can be registered again.' });
    },
  });

  return (
    <Card
      title="Users"
      action={
        <Button size="sm" onClick={() => setEditor({ mode: 'create' })}>
          Add user
        </Button>
      }
    >
      {notice && (
        <Alert tone={notice.tone} className="mb-4">
          {notice.message}
        </Alert>
      )}

      <AdminRecordFilters className="xl:gap-2" value={recordFilters} inTrash={inTrash} onChange={(patch) => { setRecordFilters({ ...recordFilters, ...patch }); setPage(1); }}>
        <TrashToggle superAdminOnly value={filters.trashed} onChange={(trashed) => updateFilter({ trashed })} />
        <label className="grid min-w-0 gap-1 text-xs font-medium text-ink-muted sm:w-44">
          Search users
          <input
            aria-label="Search users by name or email"
            className="h-10 w-full rounded-lg border border-line bg-white px-3 text-sm text-ink"
            placeholder="Name or email"
            value={filters.search}
            onChange={(e) => updateFilter({ search: e.target.value })}
          />
        </label>
        <label className="grid gap-1 text-xs font-medium text-ink-muted sm:w-36">
          Role
        <select
          aria-label="Filter by role"
          className="h-10 w-full rounded-lg border border-line bg-white px-3 text-sm text-ink focus:border-navy-500 focus:outline-none"
          value={filters.role}
          onChange={(e) => updateFilter({ role: e.target.value })}
        >
          {ROLE_OPTIONS.map((r) => (
            <option key={r} value={r}>
              {r ? r[0].toUpperCase() + r.slice(1) : 'All roles'}
            </option>
          ))}
        </select>
        </label>
        <label className="grid gap-1 text-xs font-medium text-ink-muted sm:w-36">
          Status
        <select
          aria-label="Filter by status"
          className="h-10 w-full rounded-lg border border-line bg-white px-3 text-sm text-ink focus:border-navy-500 focus:outline-none"
          value={filters.status}
          onChange={(e) => updateFilter({ status: e.target.value })}
        >
          {STATUS_OPTIONS.map((s) => (
            <option key={s} value={s}>
              {s ? s[0].toUpperCase() + s.slice(1) : 'All statuses'}
            </option>
          ))}
        </select>
        </label>
      </AdminRecordFilters>

      {isPending && <LoadingState label="Loading users…" />}
      {isError && <ErrorState description={error?.message} onRetry={() => refetch()} />}

      {!isPending && !isError && users.length === 0 && (
        <EmptyState
          title={inTrash ? 'Trash is empty' : 'No users found'}
          description={inTrash ? `Deleted users will appear here until restored${isSuperAdmin ? ' or permanently deleted' : ''}.` : 'Try adjusting the filters above.'}
        />
      )}

      {!isPending && !isError && users.length > 0 && (
        <div className="overflow-x-auto">
          <ResponsiveTable className="w-full text-left text-sm">
            <thead>
              <tr className="border-b border-line text-xs uppercase tracking-wide text-ink-muted">
                <th className="py-2 pr-4 font-medium">Name</th>
                <th className="py-2 pr-4 font-medium">Email</th>
                <th className="py-2 pr-4 font-medium">Role</th>
                <th className="py-2 pr-4 font-medium">Status</th>
                <th className="py-2 font-medium">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-line">
              {users.map((u) => (
                <tr key={u.id} className={u.deleted_at ? 'text-ink-muted' : undefined}>
                  <td className="py-3 pr-4 text-ink">
                    {u.full_name}
                    {u.id === me?.id && <span className="ml-2 text-xs text-ink-muted">(you)</span>}
                  </td>
                  <td className="py-3 pr-4 text-ink-muted">{u.email}</td>
                  <td className="py-3 pr-4 text-ink-muted">{u.role_label}</td>
                  <td className="py-3 pr-4">
                    {u.deleted_at ? (
                      <DeletedBadge deletedAt={u.deleted_at} />
                    ) : (
                      <Badge tone={u.status === 'active' ? 'success' : 'danger'}>{u.status_label}</Badge>
                    )}
                  </td>
                  <td className="py-3">
                    {u.deleted_at ? (
                      <div className="flex flex-wrap gap-2">
                        <IconActionButton icon="restore" label={`Restore ${u.full_name}`} onClick={() => act(() => userApi.restore(u.id), 'User restored.', 'Failed to restore user.')} />
                        {isSuperAdmin && <IconActionButton icon="trash" label={`Delete permanently ${u.full_name}`} onClick={() => { setPendingPermanentDelete(u); setDeleteConfirmation(''); }} />}
                      </div>
                    ) : (
                      <div className="flex flex-wrap gap-2">
                        {me?.role === ROLES.ADMIN && <IconActionLink to={'/admin/audit-logs?user_id=' + u.id} icon="clipboard" label={'History for ' + u.full_name} />}
                        <IconActionButton icon="edit" label={`Edit ${u.full_name}`} onClick={() => setEditor({ mode: 'edit', user: u })} />
                        {u.status === 'active' ? (
                          <IconActionButton
                            icon="pause"
                            label={`Suspend ${u.full_name}`}
                            disabled={u.id === me?.id}
                            onClick={() => setPendingAccountAction({ user: u, kind: 'suspend' })}
                          />
                        ) : u.status === 'suspended' ? (
                          <IconActionButton
                            icon="check"
                            label={`Activate ${u.full_name}`}
                            onClick={() => act(() => userApi.activate(u.id), 'User activated.', 'Failed to activate user.')}
                          />
                        ) : (
                          <IconActionButton icon="restore" label={`Restore access for ${u.full_name}`} onClick={() => setPendingAccountAction({ user: u, kind: 'restore' })} />
                        )}
                        {me?.role === ROLES.ADMIN && u.id !== me.id && <IconActionButton icon="flag" label={'Flag ' + u.full_name} onClick={() => setPendingAccountAction({ user: u, kind: 'flag' })} />}
                        {u.status !== 'terminated' && u.id !== me?.id && (
                          <IconActionButton icon="terminate" label={`Terminate ${u.full_name}`} onClick={() => setPendingAccountAction({ user: u, kind: 'terminate' })} />
                        )}
                        <IconActionButton
                          icon="trash"
                          label={`Delete ${u.full_name}`}
                          disabled={u.id === me?.id}
                          title={u.id === me?.id ? 'You cannot delete your own account here' : `Delete ${u.full_name}`}
                          onClick={() => setPendingDelete(u)}
                        />
                      </div>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </ResponsiveTable>
        </div>
      )}

      <Pagination meta={data?.meta} onChange={setPage} />

      {editor && (
        <UserEditor
          mode={editor.mode}
          user={editor.user}
          barangays={barangays}
          isSelf={editor.user?.id === me?.id}
          onClose={() => setEditor(null)}
          onSaved={async (message) => {
            setEditor(null);
            await invalidate();
            setNotice({ tone: 'success', message });
          }}
        />
      )}

      <ConfirmDialog
        open={Boolean(pendingDelete)}
        onClose={() => {
          setPendingDelete(null);
          deleteMutation.reset();
        }}
        onConfirm={() => deleteMutation.mutate(pendingDelete.id)}
        title="Delete this user?"
        description={pendingDelete ? `${pendingDelete.full_name} (${pendingDelete.email})` : undefined}
        confirmLabel="Delete user"
        tone="primary"
        loading={deleteMutation.isPending}
        error={deleteMutation.error?.message}
      >
        <p className="text-sm text-ink-muted">
          The account is moved to the trash: it can no longer sign in and disappears from lists, but its
          bookings, payments and messages stay on record. You can restore it later.
        </p>
      </ConfirmDialog>
      {isSuperAdmin && <ConfirmDialog
        open={Boolean(pendingPermanentDelete)}
        onClose={() => {
          setPendingPermanentDelete(null);
          setDeleteConfirmation('');
          permanentDeleteMutation.reset();
        }}
        onConfirm={() => permanentDeleteMutation.mutate({ id: pendingPermanentDelete.id, confirmation: deleteConfirmation })}
        title="Permanently delete this user?"
        description={pendingPermanentDelete ? `${pendingPermanentDelete.full_name} (${pendingPermanentDelete.email})` : undefined}
        confirmLabel="Confirm permanent deletion"
        tone="primary"
        loading={permanentDeleteMutation.isPending}
        disabled={deleteConfirmation !== 'DELETE'}
        error={permanentDeleteMutation.error?.message}
      >
        <p className="text-sm text-ink-muted">
          This cannot be undone. The account and all linked conversations, messages, bookings, payments,
          reviews, and provider records will be removed for everyone. The email can be registered again.
        </p>
        <Input
          label="Type DELETE to confirm"
          value={deleteConfirmation}
          onChange={(e) => setDeleteConfirmation(e.target.value)}
          autoComplete="off"
          className="mt-4"
        />
      </ConfirmDialog>}
      <ConfirmDialog
        open={Boolean(pendingAccountAction)}
        onClose={() => { setPendingAccountAction(null); setAccountActionError(null); setAccountBasis(''); setReasonCategory(''); setAccountReason(''); setSuspensionDays('1'); }}
        onConfirm={submitAccountAction}
        title={`${pendingAccountAction?.kind === 'restore' ? 'Restore' : pendingAccountAction?.kind === 'suspend' ? 'Suspend' : pendingAccountAction?.kind === 'flag' ? 'Flag' : 'Terminate'} ${pendingAccountAction?.user.full_name ?? 'account'}?`}
        confirmLabel={pendingAccountAction?.kind === 'restore' ? 'Restore access' : pendingAccountAction?.kind === 'suspend' ? 'Suspend account' : pendingAccountAction?.kind === 'flag' ? 'Flag account' : 'Terminate account'}
        tone={pendingAccountAction?.kind === 'suspend' ? 'danger' : 'primary'}
        loading={accountActionBusy}
        error={accountActionError}
      >
        <div className="space-y-3">
          {pendingAccountAction?.kind !== 'restore' && (
            <>
              <Select label="Violation basis" required value={accountBasis} onChange={(event) => setAccountBasis(event.target.value)} options={[{ value: '', label: 'Select a basis' }, ...VIOLATION_BASES.map(([value, label]) => ({ value, label }))]} />
              <Select label="Reason" required value={reasonCategory} onChange={(event) => setReasonCategory(event.target.value)} options={[{ value: '', label: 'Select a reason' }, ...VIOLATION_REASONS.map(([value, label]) => ({ value, label }))]} />
            </>
          )}
          {pendingAccountAction?.kind === 'suspend' && <Input label="Duration in days (1–15)" type="number" min="1" max="15" required value={suspensionDays} onChange={(event) => setSuspensionDays(event.target.value)} />}
          <Input label={pendingAccountAction?.kind === 'restore' ? 'Reason' : 'Comment'} required minLength={5} maxLength={1000} value={accountReason} onChange={(event) => setAccountReason(event.target.value)} hint={accountBasis === 'other' || reasonCategory === 'other' ? 'Describe the custom basis or reason.' : 'Briefly explain the decision.'} />
        </div>
      </ConfirmDialog>
    </Card>
  );
}

function UserEditor({ mode, user, barangays, isSelf, onClose, onSaved }) {
  const isEdit = mode === 'edit';
  const [form, setForm] = useState(isEdit ? formFromUser(user) : EMPTY_FORM);

  const mutation = useMutation({
    mutationFn: (payload) => (isEdit ? userApi.update(user.id, payload) : userApi.create(payload)),
    onSuccess: () => onSaved(isEdit ? 'User updated.' : 'User created.'),
  });

  const set = (field) => (event) => setForm({ ...form, [field]: event.target.value });

  const submit = (event) => {
    event.preventDefault();
    const payload = {
      first_name: form.first_name,
      last_name: form.last_name,
      email: form.email,
      phone: form.phone || null,
      barangay_id: form.barangay_id || null,
      role: form.role,
    };
    if (form.password || !isEdit) payload.password = form.password;
    mutation.mutate(payload);
  };

  const err = mutation.error;

  return (
    <Modal
      open
      onClose={onClose}
      title={isEdit ? 'Edit user' : 'Add user'}
      description={isEdit ? user.email : 'The account is active immediately; no verification email is sent.'}
      footer={
        <>
          <Button variant="subtle" onClick={onClose} disabled={mutation.isPending}>
            Cancel
          </Button>
          <Button type="submit" form="user-editor-form" loading={mutation.isPending}>
            {isEdit ? 'Save changes' : 'Create user'}
          </Button>
        </>
      }
    >
      <form id="user-editor-form" onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
        {err && !Object.keys(err.errors ?? {}).length && (
          <Alert tone="error" className="sm:col-span-2">
            {err.message}
          </Alert>
        )}
        <Input label="First name" required value={form.first_name} onChange={set('first_name')} error={fieldError(err, 'first_name')} />
        <Input label="Last name" required value={form.last_name} onChange={set('last_name')} error={fieldError(err, 'last_name')} />
        <Input label="Email" type="email" required value={form.email} onChange={set('email')} error={fieldError(err, 'email')} className="sm:col-span-2" />
        <Input label="Mobile number" value={form.phone} onChange={set('phone')} placeholder="09171234567" inputMode="numeric" maxLength={11} pattern="09[0-9]{9}" error={fieldError(err, 'phone')} />
        <Select
          label="Role"
          value={form.role}
          onChange={set('role')}
          disabled={isSelf}
          hint={isSelf ? 'You cannot change your own role.' : undefined}
          error={fieldError(err, 'role')}
          options={Object.entries(ROLE_LABELS).filter(([value]) => value !== ROLES.SUPER_ADMIN).map(([value, label]) => ({ value, label }))}
        />
        <Select
          label="Barangay"
          value={form.barangay_id}
          onChange={set('barangay_id')}
          error={fieldError(err, 'barangay_id')}
          options={[{ value: '', label: 'Not set' }, ...barangays.map((b) => ({ value: String(b.id), label: b.name }))]}
        />
        <Input
          label={isEdit ? 'New password' : 'Password'}
          type="password"
          required={!isEdit}
          value={form.password}
          onChange={set('password')}
          hint={isEdit ? 'Leave blank to keep the current password.' : 'At least 8 characters with letters and numbers.'}
          error={fieldError(err, 'password')}
          autoComplete="new-password"
        />
      </form>
    </Modal>
  );
}
