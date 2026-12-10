/** Implements the violation list screen and connects its controls to the relevant data and actions. */

import { ResponsiveTable } from '@/components/ui/ResponsiveTable';
import { useState } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Card } from '@/components/ui/Card';
import { Alert } from '@/components/ui/Alert';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Input } from '@/components/ui/Input';
import { Select } from '@/components/ui/Select';
import { RowActions } from '@/components/ui/RowActions';
import { TrashToggle, DeletedBadge } from '@/components/ui/TrashToggle';
import { AdminRecordFilters } from '@/components/ui/AdminRecordFilters';
import { BulkArchiveControls } from '@/components/ui/BulkArchiveControls';
import { Pagination } from '@/components/ui/Pagination';
import { LoadingState, ErrorState, EmptyState } from '@/components/ui/States';
import { violationApi } from '@/services/api/admin/violationApi';
import { queryKeys } from '@/services/api/queryClient';
import { useAuth } from '@/hooks/useAuth';
import { ROLES } from '@/constants';

const STATUS_OPTIONS = ['open', 'reviewed', 'dismissed', 'actioned'];
const STATUS_TONE = { open: 'warning', reviewed: 'info', dismissed: 'neutral', actioned: 'danger' };
const MUTE_DURATIONS = [
  { value: '1', label: '1 Hour' }, { value: '6', label: '6 Hours' },
  { value: '12', label: '12 Hours' }, { value: '24', label: '24 Hours' },
  { value: '72', label: '3 Days' }, { value: '168', label: '7 Days' },
  { value: 'custom', label: 'Custom Duration' },
];
const manilaTime = new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Manila' });

/**
 * Renders the violation list screen. It calls violationApi.list and violationApi.restore, reads
 * cached query results and their loading or error state, tracks requests that change data.
 */
export default function ViolationListPage() {
  const queryClient = useQueryClient();
  const canMute = useAuth().role === ROLES.ADMIN;
  const [status, setStatus] = useState('open');
  const [trashed, setTrashed] = useState('');
  const [recordFilters, setRecordFilters] = useState({ sort: 'newest', start_date: '', end_date: '' });
  const [page, setPage] = useState(1);
  const [notice, setNotice] = useState(null);
  const [pendingDelete, setPendingDelete] = useState(null);
  const [muteTarget, setMuteTarget] = useState(null);
  const [duration, setDuration] = useState('1');
  const [customHours, setCustomHours] = useState('');
  const [selectedIds, setSelectedIds] = useState([]);
  const inTrash = trashed === 'only';
  // The trash shows every deleted violation regardless of its status.
  const params = { ...(inTrash ? { trashed } : { admin_status: status }), ...Object.fromEntries(Object.entries(recordFilters).filter(([, v]) => v)), page };

  const { data, isPending, isError, error, refetch } = useQuery({
    queryKey: queryKeys.admin.violations(params),
    /**
     * Loads the data associated with this query key. It calls violationApi.list.
     */
    queryFn: () => violationApi.list(params),
    refetchInterval: canMute ? 15000 : false,
  });

  const violations = data?.items ?? [];
  /**
   * Handles invalidate for violation list. It marks related queries for refresh.
   */
  const invalidate = () => queryClient.invalidateQueries({ queryKey: ['admin', 'violations'] });

  const muteHours = Number(duration === 'custom' ? customHours : duration);
  const validMuteHours = Number.isInteger(muteHours) && muteHours >= 1 && muteHours <= 720;
  const muteMutation = useMutation({
    mutationFn: ({ id, hours }) => violationApi.act(id, 'mute', { duration_hours: hours }),
    onSuccess: async () => {
      await invalidate();
      setMuteTarget(null);
      setNotice({ tone: 'success', message: 'Chat mute applied.' });
    },
    onError: invalidate,
  });

  const restoreMutation = useMutation({
    mutationFn: violationApi.restore,
    /**
     * Updates the interface after the request succeeds.
     */
    onSuccess: () => {
      invalidate();
      setNotice({ tone: 'success', message: 'Violation restored.' });
    },
    /**
     * Handles a request failure so the caller or screen can report it. Receives err.
     */
    onError: (err) => setNotice({ tone: 'error', message: err?.message ?? 'Failed to restore violation.' }),
  });

  const deleteMutation = useMutation({
    mutationFn: violationApi.remove,
    /**
     * Updates the interface after the request succeeds.
     */
    onSuccess: () => {
      invalidate();
      setPendingDelete(null);
      setNotice({ tone: 'success', message: 'Violation moved to trash.' });
    },
  });

  return (
    <Card title="Chat Moderation Cases" action={<TrashToggle superAdminOnly value={trashed} onChange={(v) => { setTrashed(v); setPage(1); }} />}>
      {notice && (
        <Alert tone={notice.tone} className="mb-4">
          {notice.message}
        </Alert>
      )}

      {!inTrash && (
        <div className="mb-4">
          <select
            aria-label="Filter by status"
            className="h-10 rounded-lg border border-line bg-white px-3 text-sm text-ink focus:border-navy-500 focus:outline-none"
            value={status}
            onChange={(e) => {
              setStatus(e.target.value);
              setPage(1);
            }}
          >
            {STATUS_OPTIONS.map((s) => (
              <option key={s} value={s}>
                {s[0].toUpperCase() + s.slice(1)}
              </option>
            ))}
          </select>
        </div>
      )}

      <AdminRecordFilters value={recordFilters} inTrash={inTrash} onChange={(patch) => { setRecordFilters({ ...recordFilters, ...patch }); setPage(1); }} />

      {isPending && <LoadingState label="Loading violations…" />}
      {isError && <ErrorState description={error?.message} onRetry={() => refetch()} />}

      {!isPending && !isError && violations.length === 0 && (
        <EmptyState
          title={inTrash ? 'Trash is empty' : 'Nothing here'}
          description={inTrash ? 'Deleted violations will appear here until restored.' : 'No violations match this status.'}
        />
      )}

      {!isPending && !isError && violations.length > 0 && (
        <div className="overflow-x-auto">
          <BulkArchiveControls resource="chat-violations" rows={violations} selectedIds={selectedIds} onSelectionChange={setSelectedIds} onArchived={(count) => { invalidate(); setNotice({ tone: 'success', message: `${count} case${count === 1 ? '' : 's'} archived.` }); }} />
          <ResponsiveTable className="w-full text-left text-sm">
            <thead>
              <tr className="border-b border-line text-xs uppercase tracking-wide text-ink-muted">
                <th className="py-2 pr-3"><span className="sr-only">Select</span></th>
                <th className="py-2 pr-4 font-medium">User</th>
                <th className="py-2 pr-4 font-medium">Category</th>
                <th className="py-2 pr-4 font-medium">Flag severity</th>
                <th className="py-2 pr-4 font-medium">Status</th>
                <th className="py-2 font-medium">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-line">
              {violations.map((v) => {
                const muteExpiry = Date.parse(v.user?.chat_muted_until);
                const muted = muteExpiry > Date.now();
                return (
                <tr key={v.id}>
                  <td className="py-3 pr-3">{!v.deleted_at && <input type="checkbox" aria-label={`Select case ${v.id}`} checked={selectedIds.includes(v.id)} onChange={(event) => setSelectedIds(event.target.checked ? [...selectedIds, v.id] : selectedIds.filter((id) => id !== v.id))} />}</td>
                  <td className="py-3 pr-4 text-ink">
                    {v.deleted_at ? (
                      <span className="font-medium">{v.user?.full_name ?? 'Unknown user'}</span>
                    ) : (
                      <Link to={`/admin/violations/${v.id}`} className="font-medium hover:underline">
                        {v.user?.full_name ?? 'Unknown user'}
                      </Link>
                    )}
                  </td>
                  <td className="py-3 pr-4 text-ink-muted">{v.category_label}</td>
                  <td className="py-3 pr-4 text-ink-muted">{v.severity}</td>
                  <td className="py-3 pr-4">
                    <span className="inline-flex flex-wrap items-center gap-1.5">
                      <Badge tone={STATUS_TONE[v.admin_status] ?? 'neutral'}>{v.admin_status_label}</Badge>
                      <DeletedBadge deletedAt={v.deleted_at} />
                      {canMute && v.user && (muted
                        ? <Badge tone="warning">Muted until {manilaTime.format(muteExpiry)} (Philippine time)</Badge>
                        : <Badge tone="neutral">Not muted</Badge>)}
                    </span>
                  </td>
                  <td className="py-3">
                    <div className="flex flex-wrap items-center gap-2">
                    {canMute && v.user && !v.deleted_at && !muted && (
                      <Button size="sm" variant="outline" aria-label={`Mute ${v.user.full_name}`} onClick={() => {
                        muteMutation.reset();
                        setDuration('1');
                        setCustomHours('');
                        setMuteTarget(v);
                      }}>Mute</Button>
                    )}
                    <RowActions
                      record={v}
                      busy={restoreMutation.isPending && restoreMutation.variables === v.id}
                      onDelete={setPendingDelete}
                      onRestore={(row) => restoreMutation.mutate(row.id)}
                    />
                    </div>
                  </td>
                </tr>
                );
              })}
            </tbody>
          </ResponsiveTable>
        </div>
      )}

      <Pagination meta={data?.meta} onChange={setPage} />

      {canMute && <ConfirmDialog
        open={Boolean(muteTarget)}
        onClose={() => setMuteTarget(null)}
        onConfirm={() => muteMutation.mutate({ id: muteTarget.id, hours: muteHours })}
        title="Mute user?"
        description={muteTarget ? `${muteTarget.user.full_name} · ${muteTarget.category_label}` : undefined}
        confirmLabel="Mute user"
        loading={muteMutation.isPending}
        disabled={!validMuteHours}
        error={muteMutation.error?.message}
      >
        <div className="space-y-3">
          <Select label="Mute duration" value={duration} options={MUTE_DURATIONS} onChange={(event) => setDuration(event.target.value)} />
          {duration === 'custom' && <Input label="Duration in hours" type="number" min={1} max={720} step={1}
            value={customHours} onChange={(event) => setCustomHours(event.target.value)} hint="Enter 1 to 720 whole hours." />}
        </div>
      </ConfirmDialog>}

      <ConfirmDialog
        open={Boolean(pendingDelete)}
        onClose={() => {
          setPendingDelete(null);
          deleteMutation.reset();
        }}
        onConfirm={() => deleteMutation.mutate(pendingDelete.id)}
        title="Delete this violation?"
        description={pendingDelete ? `${pendingDelete.user?.full_name ?? 'Unknown user'} - ${pendingDelete.category_label}` : undefined}
        confirmLabel="Delete violation"
        tone="danger"
        loading={deleteMutation.isPending}
        error={deleteMutation.error?.message}
      >
        <p className="text-sm text-ink-muted">
          It leaves the moderation queue but stays on record in the trash and the audit log. Use Dismiss
          on the violation itself if it was reviewed and needs no action.
        </p>
      </ConfirmDialog>
    </Card>
  );
}
