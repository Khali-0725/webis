/** Implements the review list screen and connects its controls to the relevant data and actions. */

import { DecisionReasonFields } from '@/components/ui/DecisionReasonFields';
import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Card } from '@/components/ui/Card';
import { IconActionButton } from '@/components/ui/IconActionButton';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { AdminRecordFilters } from '@/components/ui/AdminRecordFilters';
import { BulkArchiveControls } from '@/components/ui/BulkArchiveControls';
import { Pagination } from '@/components/ui/Pagination';
import { LoadingState, ErrorState, EmptyState } from '@/components/ui/States';
import { reviewApi } from '@/services/api/reviewApi';

/**
 * Renders the admin review list screen. It calls reviewApi.adminList and
 * reviewApi.adminRestore, reads cached query results and their loading or error state, tracks
 * requests that change data.
 */
export default function AdminReviewListPage() {
  const [trashed, setTrashed] = useState('');
  const [sort, setSort] = useState('newest');
  const [dates, setDates] = useState({ start_date: '', end_date: '' });
  const [page, setPage] = useState(1);
  const [selected, setSelected] = useState(null);
  const [action, setAction] = useState('hide');
  const [reason, setReason] = useState('');
  const [reasonCategory, setReasonCategory] = useState('');
  const reasonPayload = { reason_category: reasonCategory, ...(reasonCategory === 'other' ? { reason: reason.trim() } : {}) };
  const [selectedIds, setSelectedIds] = useState([]);
  const queryClient = useQueryClient();
  const params = { ...(trashed ? { trashed } : {}), sort, ...Object.fromEntries(Object.entries(dates).filter(([, v]) => v)), page };
  const { data, isPending, isError, error, refetch } = useQuery({ queryKey: ['admin', 'reviews', params], queryFn: () => reviewApi.adminList(params) });
  const mutation = useMutation({ mutationFn: () => {
    if (action === 'restore') return reviewApi.adminRestore(selected.id);
    if (action === 'archive') return reviewApi.adminArchive(selected.id, reasonPayload);
    return reviewApi.adminVisibility(selected.id, action === 'show', reasonPayload);
  }, onSuccess: () => { setSelected(null); setReason(''); setReasonCategory(''); queryClient.invalidateQueries({ queryKey: ['admin', 'reviews'] }); } });
  /**
   * Handles select for review list. Receives review, nextAction.
   */
  const select = (review, nextAction) => { setSelected(review); setAction(nextAction); setReason(''); setReasonCategory(''); mutation.reset(); };

  return <Card title="Review Records">
    <div className="mb-4 print:hidden"><select aria-label="Review records" value={trashed} onChange={(e) => { setTrashed(e.target.value); setPage(1); }} className="h-10 rounded-lg border border-line bg-white px-3 text-sm"><option value="">Active</option><option value="only">Archived</option><option value="with">All</option></select></div>
    <AdminRecordFilters value={{ sort, ...dates }} inTrash={trashed === 'only'} onChange={(patch) => { if (patch.sort) setSort(patch.sort); else setDates({ ...dates, ...patch }); setPage(1); }} />
    {isPending && <LoadingState label="Loading reviews…" />}
    {isError && <ErrorState description={error?.message} onRetry={() => refetch()} />}
    {!isPending && !isError && <BulkArchiveControls resource="reviews" rows={data.items} selectedIds={selectedIds} onSelectionChange={setSelectedIds} onArchived={() => queryClient.invalidateQueries({ queryKey: ['admin', 'reviews'] })} />}
    {!isPending && !isError && data.items.length === 0 && <EmptyState title="No review records" description="No reviews match this view." />}
    {!isPending && !isError && data.items.length > 0 && <div className="space-y-3">{data.items.map((review) => <div key={review.id} className="rounded-lg border border-line p-4">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div className="flex items-start gap-3">
          {!review.deleted_at && <input type="checkbox" aria-label={`Select review ${review.id}`} checked={selectedIds.includes(review.id)} onChange={(event) => setSelectedIds(event.target.checked ? [...selectedIds, review.id] : selectedIds.filter((id) => id !== review.id))} />}
          <div><p className="font-semibold text-ink">{review.service_title || `Booking #${review.booking_id}`} · {review.rating}/5</p><p className="text-xs text-ink-muted">{review.client?.full_name} · {review.created_at?.slice(0, 10)} · {review.deleted_at ? 'Archived' : review.is_visible ? 'Public' : 'Hidden'}</p></div>
        </div>
        <div className="flex flex-wrap gap-2">{review.deleted_at ? <IconActionButton icon="restore" label={`Restore review ${review.id} as hidden`} onClick={() => select(review, 'restore')} /> : <><IconActionButton icon={review.is_visible ? 'eyeOff' : 'eye'} label={`${review.is_visible ? 'Hide' : 'Show'} review ${review.id}`} onClick={() => select(review, review.is_visible ? 'hide' : 'show')} /><IconActionButton icon="archive" label={`Archive review ${review.id}`} onClick={() => select(review, 'archive')} /></>}</div>
      </div>
      {review.comment && <p className="mt-2 text-sm text-ink-muted">{review.comment}</p>}
    </div>)}</div>}
    <Pagination meta={data?.meta} onChange={setPage} />
    <ConfirmDialog open={Boolean(selected)} onClose={() => setSelected(null)} onConfirm={() => mutation.mutate()} disabled={action !== 'restore' && (!reasonCategory || (reasonCategory === 'other' && reason.trim().length < 5))} title={`${action[0]?.toUpperCase()}${action.slice(1)} review?`} description={selected?.service_title} confirmLabel={action === 'restore' ? 'Restore hidden' : `${action[0]?.toUpperCase()}${action.slice(1)} review`} tone={action === 'archive' ? 'danger' : 'primary'} loading={mutation.isPending} error={mutation.error?.message}>
      {action !== 'restore' && <DecisionReasonFields category={reasonCategory} onCategory={setReasonCategory} reason={reason} onReason={setReason} maxLength={500} />}
      {action === 'restore' && <p className="text-sm text-ink-muted">The review will return as hidden until an administrator chooses to show it.</p>}
    </ConfirmDialog>
  </Card>;
}
