/** Implements the appeal list screen and connects its controls to the relevant data and actions. */

import { APPEAL_REASONS, DecisionReasonFields } from '@/components/ui/DecisionReasonFields';
import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Pagination } from '@/components/ui/Pagination';
import { LoadingState, ErrorState, EmptyState } from '@/components/ui/States';
import { appealApi } from '@/services/api/appealApi';
import { showFeedback } from '@/utils/feedback';

/**
 * Renders the appeal list screen. It calls appealApi.list and appealApi.decide, reads cached
 * query results and their loading or error state, tracks requests that change data.
 */
export default function AppealListPage() {
  const [page, setPage] = useState(1);
  const [selected, setSelected] = useState(null);
  const [decision, setDecision] = useState('');
  const [rationale, setRationale] = useState('');
  const [reasonCategory, setReasonCategory] = useState('');
  const queryClient = useQueryClient();
  const { data, isPending, isError, error, refetch } = useQuery({ queryKey: ['admin', 'appeals', page], queryFn: () => appealApi.list({ page }) });
  const mutation = useMutation({
    /**
     * Runs the request or operation for this mutation. It calls appealApi.decide.
     */
    mutationFn: () => appealApi.decide(selected.id, { decision, reason_category: reasonCategory, ...(reasonCategory === 'other' ? { rationale: rationale.trim() } : {}) }),
    /**
     * Updates the interface after the request succeeds. It marks related queries for refresh.
     */
    onSuccess: () => { setSelected(null); setDecision(''); setRationale(''); setReasonCategory(''); queryClient.invalidateQueries({ queryKey: ['admin', 'appeals'] }); showFeedback('success', 'Appeal updated', 'The appeal decision was saved.'); },
    /**
     * Handles a request failure so the caller or screen can report it. Receives error.
     */
    onError: (error) => showFeedback('error', 'Appeal update failed', error?.message ?? 'Could not save the appeal decision.'),
  });

  return <Card title="Suspension Appeals">
    {isPending && <LoadingState label="Loading appeals…" />}
    {isError && <ErrorState description={error?.message} onRetry={() => refetch()} />}
    {!isPending && !isError && data.items.length === 0 && <EmptyState title="No appeals" description="Appeals from suspended accounts will appear here." />}
    {!isPending && !isError && data.items.length > 0 && <div className="space-y-3">{data.items.map((item) => <div key={item.id} className="rounded-lg border border-line p-4"><div className="flex flex-wrap items-start justify-between gap-3"><div><p className="font-semibold text-ink">{item.user?.first_name} {item.user?.last_name} · {item.user?.email}</p><p className="mt-1 text-xs text-ink-muted">Submitted {new Date(item.created_at).toLocaleString('en-PH')} · {item.status}</p></div>{item.status === 'pending' && <Button size="sm" onClick={() => { setSelected(item); setDecision(''); setRationale(''); setReasonCategory(''); mutation.reset(); }}>Review</Button>}</div><p className="mt-3 whitespace-pre-wrap text-sm text-ink-muted">{item.explanation}</p>{item.decision_rationale && <p className="mt-2 text-sm text-ink-muted">Decision: {item.decision_rationale}</p>}</div>)}</div>}
    <Pagination meta={data?.meta} onChange={setPage} />
    <ConfirmDialog open={Boolean(selected)} onClose={() => { setSelected(null); mutation.reset(); }} onConfirm={() => mutation.mutate()} title="Decide this suspension appeal?" description={selected?.user?.email} confirmLabel={decision === 'approved' ? 'Approve appeal' : decision === 'rejected' ? 'Reject appeal' : 'Choose a decision'} loading={mutation.isPending} disabled={!decision || !reasonCategory || (reasonCategory === 'other' && rationale.trim().length < 10)} error={mutation.error?.message}>
      <div className="space-y-3"><label className="block text-sm text-ink">Decision<select required value={decision} onChange={(e) => setDecision(e.target.value)} className="mt-1 block h-10 w-full rounded-lg border border-line bg-white px-2"><option value="" disabled>Select a decision</option><option value="approved">Approve and restore access</option><option value="rejected">Reject appeal</option></select></label><DecisionReasonFields options={APPEAL_REASONS} category={reasonCategory} onCategory={setReasonCategory} reason={rationale} onReason={setRationale} maxLength={3000} /></div>
    </ConfirmDialog>
  </Card>;
}
