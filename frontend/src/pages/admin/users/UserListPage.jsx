/** Implements the user list screen and connects its controls to the relevant data and actions. */

import { APPEAL_REASONS, DecisionReasonFields } from '@/components/ui/DecisionReasonFields';
import { ResponsiveTable } from '@/components/ui/ResponsiveTable';
import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { IconActionButton } from '@/components/ui/IconActionButton';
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

const ROLE_OPTIONS = ['', ROLES.CLIENT, ROLES.PROVIDER, ROLES.ADMIN];
const ADMIN_ROLE_OPTIONS = [ROLES.CLIENT, ROLES.PROVIDER];
const VIOLATION_BASES = [
  ['booking_record', 'Booking record'], ['user_report', 'User report'], ['chat_violation', 'Chat violation'],
  ['verification_record', 'Verification record'], ['account_review', 'Account review'], ['other', 'Others'],
];
const STATUS_OPTIONS = ['', 'active', 'suspended'];
const ADMIN_STATUS_OPTIONS = ['active', 'suspended'];

const EMPTY_FORM = {
  first_name: '',
  last_name: '',
  email: '',
  phone: '',
  role: 'client',
  barangay_id: '',
  password: '',
};

/**
 * Handles form from user for user list. Receives user.
 */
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

/**
 * Renders the user list screen. It calls userApi.list and publicApi.listBarangays, reads cached
 * query results and their loading or error state, tracks requests that change data.
 */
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

  const roleOptions = isSuperAdmin ? ROLE_OPTIONS : ADMIN_ROLE_OPTIONS;
  const statusOptions = isSuperAdmin ? STATUS_OPTIONS : ADMIN_STATUS_OPTIONS;
  const selectedRole = roleOptions.includes(filters.role) ? filters.role : roleOptions[0];
  const selectedStatus = statusOptions.includes(filters.status) ? filters.status : statusOptions[0];
  const params = {
    ...Object.fromEntries(Object.entries({ ...filters, ...recordFilters, role: selectedRole, status: selectedStatus }).filter(([, v]) => v)),
    page,
  };
  const inTrash = filters.trashed === 'only';

  const { data, isPending, isError, error, refetch } = useQuery({
    queryKey: queryKeys.admin.users(params),
    /**
     * Loads the data associated with this query key. It calls userApi.list.
     */
    queryFn: () => userApi.list(params),
  });

  const { data: barangays = [] } = useQuery({
    queryKey: queryKeys.public.barangays,
    queryFn: publicApi.listBarangays,
  });

  const users = data?.items ?? [];

  /**
   * Updates the filter. Receives patch.
   */
  const updateFilter = (patch) => {
    setFilters({ ...filters, ...patch });
    setPage(1);
  };

  /**
   * Handles invalidate for user list. It marks related queries for refresh.
   */
  const invalidate = () => queryClient.invalidateQueries({ queryKey: ['admin', 'users'] });

  /**
   * Handles act for user list. Receives fn, successMessage, fallback.
   */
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

  /**
   * Submits the account action. It calls userApi.suspend and userApi.restoreTerminated, marks
   * related queries for refresh.
   */
  /**
   * Validates the selected suspension or restoration reason and calls the matching user API.
   * A successful request refreshes the user list and affected audit queries before closing the dialog.
   */
  const submitAccountAction = async () => {
    if (!pendingAccountAction) return;
    const { user, kind } = pendingAccountAction;
    const payload = { basis: accountBasis, reason_category: reasonCategory, ...(reasonCategory === 'other' ? { reason: accountReason.trim() } : {}) };
    if (kind !== 'unsuspend' && (!reasonCategory || (kind === 'suspend' && !accountBasis) || (reasonCategory === 'other' && accountReason.trim().length < 5))) {
      setAccountActionError('Complete the reason and any required selections. Enter at least five characters.');
      return;
    }
    setAccountActionBusy(true);
    setAccountActionError(null);
    try {
      if (kind === 'suspend') {
        await userApi.suspend(user.id, { ...payload, days: Number(suspensionDays) });
      } else if (kind === 'unsuspend') {
        await userApi.activate(user.id);
      } else {
        await userApi.restoreTerminated(user.id, payload);
      }
      await invalidate();
      setPendingAccountAction(null);
      setAccountReason('');
      setAccountBasis('');
      setReasonCategory('');
      setSuspensionDays('1');
      setNotice({ tone: 'success', message: `Account ${kind === 'restore' ? 'restored' : kind === 'unsuspend' ? 'unsuspended' : 'suspended'}.` });
    } catch (error) {
      const message = fieldError(error, 'reason') ?? fieldError(error, 'basis') ?? fieldError(error, 'reason_category') ?? error?.message ?? 'Could not update this account.';
      setAccountActionError(message);
      showFeedback('error', 'Account update failed', message);
    } finally {
      setAccountActionBusy(false);
    }
  };

  const deleteMutation = useMutation({
    /**
     * Runs the request or operation for this mutation. It calls userApi.remove. Receives id.
     */
    mutationFn: (id) => userApi.remove(id),
    /**
     * Updates the interface after the request succeeds.
     */
    onSuccess: async () => {
      await invalidate();
      setPendingDelete(null);
      setNotice({ tone: 'success', message: 'User moved to trash. You can restore it from the Trash view.' });
    },
  });

  const permanentDeleteMutation = useMutation({
    /**
     * Runs the request or operation for this mutation. It calls userApi.permanentRemove.
     * Receives id, confirmation.
     */
    mutationFn: ({ id, confirmation }) => userApi.permanentRemove(id, confirmation),
    /**
     * Updates the interface after the request succeeds.
     */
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
        <TrashToggle value={filters.trashed} onChange={(trashed) => updateFilter({ trashed })} />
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
          value={selectedRole}
          onChange={(e) => updateFilter({ role: e.target.value })}
        >
          {roleOptions.map((r) => (
            <option key={r} value={r}>
              {isSuperAdmin ? (r ? r[0].toUpperCase() + r.slice(1) : 'All Roles') : ROLE_LABELS[r]}
            </option>
          ))}
        </select>
        </label>
        <label className="grid gap-1 text-xs font-medium text-ink-muted sm:w-36">
          Status
        <select
          aria-label="Filter by status"
          className="h-10 w-full rounded-lg border border-line bg-white px-3 text-sm text-ink focus:border-navy-500 focus:outline-none"
          value={selectedStatus}
          onChange={(e) => updateFilter({ status: e.target.value })}
        >
          {statusOptions.map((s) => (
            <option key={s} value={s}>
              {s ? s[0].toUpperCase() + s.slice(1) : 'All Statuses'}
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
                    {isSuperAdmin && (u.role === ROLES.SUPER_ADMIN || u.status === 'terminated') ? (
                      <span className="text-xs text-ink-muted">View only</span>
                    ) : u.deleted_at ? (
                      <div className="flex flex-wrap gap-2">
                        <IconActionButton icon="restore" label={`Restore ${u.full_name}`} onClick={() => act(() => userApi.restore(u.id), 'User restored.', 'Failed to restore user.')} />
                        {isSuperAdmin && <IconActionButton icon="trash" label={`Delete permanently ${u.full_name}`} onClick={() => { setPendingPermanentDelete(u); setDeleteConfirmation(''); }} />}
                      </div>
                    ) : (
                      <div className="flex flex-wrap gap-2">
                        <IconActionButton icon="edit" label={`Edit ${u.full_name}`} onClick={() => setEditor({ mode: 'edit', user: u })} />
                        {u.status === 'active' ? (
                          <IconActionButton
                            icon="suspend" className="text-red-700"
                            label={`Suspend ${u.full_name}`}
                            disabled={u.id === me?.id}
                            onClick={() => setPendingAccountAction({ user: u, kind: 'suspend' })}
                          />
                        ) : u.status === 'suspended' ? (
                          <IconActionButton
                            icon="unsuspend" className="text-emerald-700"
                            label={'Unsuspend ' + u.full_name}
                            onClick={() => setPendingAccountAction({ user: u, kind: 'unsuspend' })}
                          />
                        ) : (
                          <IconActionButton icon="restore" label={`Restore access for ${u.full_name}`} onClick={() => setPendingAccountAction({ user: u, kind: 'restore' })} />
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
          isSuperAdmin={isSuperAdmin}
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
        title={`${pendingAccountAction?.kind === 'restore' ? 'Restore' : pendingAccountAction?.kind === 'unsuspend' ? 'Unsuspend' : 'Suspend'} ${pendingAccountAction?.user.full_name ?? 'account'}?`}
        confirmLabel={pendingAccountAction?.kind === 'restore' ? 'Restore access' : pendingAccountAction?.kind === 'unsuspend' ? 'Unsuspend account' : 'Suspend account'}
        tone={pendingAccountAction?.kind === 'suspend' ? 'danger' : 'primary'}
        loading={accountActionBusy}
        error={accountActionError}
      >
        <div className="space-y-3">
          {pendingAccountAction?.kind === 'suspend' && (
            <>
              <Select label="Violation basis" required value={accountBasis} onChange={(event) => setAccountBasis(event.target.value)} options={[{ value: '', label: 'Select a basis' }, ...VIOLATION_BASES.map(([value, label]) => ({ value, label }))]} />
              <DecisionReasonFields category={reasonCategory} onCategory={setReasonCategory} reason={accountReason} onReason={setAccountReason} />
            </>
          )}
          {pendingAccountAction?.kind === 'suspend' && <Input label="Duration in days (1–15)" type="number" min="1" max="15" required value={suspensionDays} onChange={(event) => setSuspensionDays(event.target.value)} />}
          {pendingAccountAction?.kind === 'unsuspend' && <p className="text-sm text-ink-muted">This restores the user's ability to sign in.</p>}
          {pendingAccountAction?.kind === 'restore' && <DecisionReasonFields options={APPEAL_REASONS} category={reasonCategory} onCategory={setReasonCategory} reason={accountReason} onReason={setAccountReason} />}
        </div>
      </ConfirmDialog>
    </Card>
  );
}

/**
 * Renders the user editor component. It calls userApi.update and userApi.create, tracks
 * requests that change data. Receives mode, user, barangays, isSelf, onClose, onSaved.
 */
function UserEditor({ mode, user, barangays, isSelf, isSuperAdmin, onClose, onSaved }) {
  const isEdit = mode === 'edit';
  const [form, setForm] = useState(isEdit ? formFromUser(user) : { ...EMPTY_FORM, role: isSuperAdmin ? ROLES.ADMIN : ROLES.CLIENT });

  const mutation = useMutation({
    /**
     * Runs the request or operation for this mutation. It calls userApi.update and
     * userApi.create. Receives payload.
     */
    mutationFn: (payload) => (isEdit ? userApi.update(user.id, payload) : userApi.create(payload)),
    /**
     * Updates the interface after the request succeeds.
     */
    onSuccess: () => onSaved(isEdit ? 'User updated.' : 'User created.'),
  });

  /**
   * Handles set for user list. Receives field.
   */
  const set = (field) => (event) => setForm({ ...form, [field]: event.target.value });

  /**
   * Handles submit for user list. Receives event.
   */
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
          options={(isSuperAdmin ? [...ADMIN_ROLE_OPTIONS, ROLES.ADMIN] : ADMIN_ROLE_OPTIONS)
            .map((value) => ({ value, label: ROLE_LABELS[value] }))}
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
