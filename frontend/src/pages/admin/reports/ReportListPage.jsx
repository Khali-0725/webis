/** Implements the report list screen and connects its controls to the relevant data and actions. */

import { DecisionReasonFields } from '@/components/ui/DecisionReasonFields';
import { ResponsiveTable } from '@/components/ui/ResponsiveTable';
import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Card } from '@/components/ui/Card';
import { IconActionButton } from '@/components/ui/IconActionButton';
import { Alert } from '@/components/ui/Alert';
import { Badge } from '@/components/ui/Badge';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Modal } from '@/components/ui/Modal';
import { RowActions } from '@/components/ui/RowActions';
import { TrashToggle, DeletedBadge } from '@/components/ui/TrashToggle';
import { AdminRecordFilters } from '@/components/ui/AdminRecordFilters';
import { BulkArchiveControls } from '@/components/ui/BulkArchiveControls';
import { Pagination } from '@/components/ui/Pagination';
import { LoadingState, ErrorState, EmptyState } from '@/components/ui/States';
import { adminReportApi } from '@/services/api/admin/reportApi';
import { queryKeys } from '@/services/api/queryClient';
import { Button } from '@/components/ui/Button';
import { exportRowsToPdf } from '@/utils/exportPdf';
import { showFeedback } from '@/utils/feedback';

const STATUS_TONE = { open: 'warning', reviewing: 'info', resolved: 'success', dismissed: 'neutral' };
const STATUS_OPTIONS = [
  { value: '', label: 'All statuses' },
  { value: 'open', label: 'Open' },
  { value: 'reviewing', label: 'Under review' },
  { value: 'resolved', label: 'Resolved' },
  { value: 'dismissed', label: 'Dismissed' },
];

/**
 * Renders the report list screen. It calls adminReportApi.list and adminReportApi.resolve,
 * reads cached query results and their loading or error state, tracks requests that change
 * data.
 */
export default function ReportListPage() {
  const queryClient = useQueryClient();
  const [page, setPage] = useState(1);
  const [status, setStatus] = useState('');
  const [trashed, setTrashed] = useState('');
  const [recordFilters, setRecordFilters] = useState({ sort: 'newest', start_date: '', end_date: '' });
  const [notice, setNotice] = useState(null);
  const [pendingDelete, setPendingDelete] = useState(null);
  const [viewing, setViewing] = useState(null);
  const [pendingDecision, setPendingDecision] = useState(null);
  const [handlingNotes, setHandlingNotes] = useState('');
  const [reasonCategory, setReasonCategory] = useState('');
  const [selectedIds, setSelectedIds] = useState([]);
  const params = { ...(status ? { status } : {}), ...(trashed ? { trashed } : {}), ...Object.fromEntries(Object.entries(recordFilters).filter(([, v]) => v)), page };

  const { data, isPending, isError, error, refetch } = useQuery({
    queryKey: queryKeys.admin.reports(params),
    /**
     * Loads the data associated with this query key. It calls adminReportApi.list.
     */
    queryFn: () => adminReportApi.list(params),
  });

  const reports = data?.items ?? [];
  /**
   * Handles invalidate for report list. It marks related queries for refresh.
   */
  const invalidate = () => queryClient.invalidateQueries({ queryKey: ['admin', 'reports'] });

  const resolveMutation = useMutation({
    /**
     * Runs the request or operation for this mutation. It calls adminReportApi.resolve.
     * Receives id.
     */
    mutationFn: ({ id, ...payload }) => adminReportApi.resolve(id, payload),
    /**
     * Updates the interface after the request succeeds.
     */
    onSuccess: () => {
      invalidate();
      setPendingDecision(null);
      setHandlingNotes(''); setReasonCategory('');
      setNotice(null);
      showFeedback('success', 'Report updated', 'The administrator decision was saved.');
    },
    /**
     * Handles a request failure so the caller or screen can report it. Receives err.
     */
    onError: (err) => { setNotice(null); showFeedback('error', 'Report update failed', err?.message ?? 'Failed to update report.'); },
  });

  const restoreMutation = useMutation({
    mutationFn: adminReportApi.restore,
    /**
     * Updates the interface after the request succeeds.
     */
    onSuccess: () => {
      invalidate();
      setNotice({ tone: 'success', message: 'Report restored.' });
    },
    /**
     * Handles a request failure so the caller or screen can report it. Receives err.
     */
    onError: (err) => setNotice({ tone: 'error', message: err?.message ?? 'Failed to restore report.' }),
  });

  const deleteMutation = useMutation({
    mutationFn: adminReportApi.remove,
    /**
     * Updates the interface after the request succeeds.
     */
    onSuccess: () => {
      invalidate();
      setPendingDelete(null);
      setNotice({ tone: 'success', message: 'Report moved to trash.' });
    },
  });

  /**
   * Handles choose decision for report list. Receives report, decision.
   */
  const chooseDecision = (report, decision) => {
    setPendingDecision({ report, decision });
    setHandlingNotes(''); setReasonCategory('');
    resolveMutation.reset();
  };

  return (
    <Card title="Reports" action={<div className="flex items-center gap-2"><Button size="sm" onClick={() => exportRowsToPdf({ filename: 'serbisyolink-reports.pdf', title: 'SERBISYOLINK Reports', columns: [{ label: 'Reporter', width: 48, value: (r) => r.reporter?.full_name ?? 'Unknown' }, { label: 'Against', width: 45, value: (r) => `${r.reportable_type} #${r.reportable_id}` }, { label: 'Reason', width: 65, value: (r) => r.reason_label }, { label: 'Status', width: 38, value: (r) => r.status_label }], rows: reports })}>Export PDF</Button><TrashToggle superAdminOnly value={trashed} onChange={(v) => { setTrashed(v); setPage(1); }} /></div>}>
      {notice && (
        <Alert tone={notice.tone} className="mb-4">
          {notice.message}
        </Alert>
      )}

      <Alert tone="info" className="mb-4">
        Final report status is decided by an administrator. “Under review” is an interim state; resolving or dismissing a report records the admin decision and notes.
      </Alert>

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
          {STATUS_OPTIONS.map((option) => (
            <option key={option.value} value={option.value}>
              {option.label}
            </option>
          ))}
        </select>
      </div>

      <AdminRecordFilters value={recordFilters} inTrash={trashed === 'only'} onChange={(patch) => { setRecordFilters({ ...recordFilters, ...patch }); setPage(1); }} />

      {isPending && <LoadingState label="Loading reports…" />}
      {isError && <ErrorState description={error?.message} onRetry={() => refetch()} />}

      {!isPending && !isError && reports.length === 0 && (
        <EmptyState
          title={trashed ? 'Trash is empty' : 'No reports here'}
          description={trashed ? 'Deleted reports will appear here until restored.' : 'User-submitted reports will appear here.'}
        />
      )}

      {!isPending && !isError && reports.length > 0 && (
        <div className="overflow-x-auto">
          <BulkArchiveControls resource="reports" rows={reports} selectedIds={selectedIds} onSelectionChange={setSelectedIds} onArchived={(count) => { invalidate(); setNotice({ tone: 'success', message: `${count} report${count === 1 ? '' : 's'} archived.` }); }} />
          <ResponsiveTable className="w-full text-left text-sm">
            <thead>
              <tr className="border-b border-line text-xs uppercase tracking-wide text-ink-muted">
                <th className="py-2 pr-3"><span className="sr-only">Select</span></th>
                <th className="py-2 pr-4 font-medium">Reporter</th>
                <th className="py-2 pr-4 font-medium">Against</th>
                <th className="py-2 pr-4 font-medium">Reason</th>
                <th className="py-2 pr-4 font-medium">Status</th>
                <th className="py-2 font-medium">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-line">
              {reports.map((r) => (
                <tr key={r.id}>
                  <td className="py-3 pr-3">{!r.deleted_at && <input type="checkbox" aria-label={`Select report ${r.id}`} checked={selectedIds.includes(r.id)} onChange={(event) => setSelectedIds(event.target.checked ? [...selectedIds, r.id] : selectedIds.filter((id) => id !== r.id))} />}</td>
                  <td className="py-3 pr-4 text-ink">{r.reporter?.full_name ?? 'Unknown'}</td>
                  <td className="py-3 pr-4 text-ink-muted">
                    {r.reportable_type} #{r.reportable_id}
                  </td>
                  <td className="py-3 pr-4 text-ink-muted">
                    <span className="block">{r.reason_label}</span>
                    {r.details && <span className="block max-w-xs truncate text-xs text-ink-soft">{r.details}</span>}
                  </td>
                  <td className="py-3 pr-4">
                    <span className="inline-flex flex-wrap items-center gap-1.5">
                      <Badge tone={STATUS_TONE[r.status] ?? 'neutral'}>{r.status_label}</Badge>
                      {r.suspension_review?.eligible && <Badge tone="warning">Suspension review eligible</Badge>}
                      <DeletedBadge deletedAt={r.deleted_at} />
                    </span>
                  </td>
                  <td className="py-3">
                    <RowActions
                      record={r}
                      busy={restoreMutation.isPending && restoreMutation.variables === r.id}
                      onDelete={setPendingDelete}
                      onRestore={(row) => restoreMutation.mutate(row.id)}
                      extra={
                        <>
                          <IconActionButton icon="eye" label={`View report ${r.id}`} onClick={() => setViewing(r)} />
                          {(r.status === 'open' || r.status === 'reviewing') && (
                          <>
                            {r.status === 'open' && <IconActionButton icon="warning" label={`Acknowledge report ${r.id}`} onClick={() => chooseDecision(r, 'reviewing')} />}
                            <IconActionButton icon="check" label={`Resolve report ${r.id}`} onClick={() => chooseDecision(r, 'resolved')} />
                            <IconActionButton icon="close" label={`Dismiss report ${r.id}`} onClick={() => chooseDecision(r, 'dismissed')} />
                          </>
                          )}
                        </>
                      }
                    />
                  </td>
                </tr>
              ))}
            </tbody>
          </ResponsiveTable>
        </div>
      )}

      <Pagination meta={data?.meta} onChange={setPage} />

      <Modal open={Boolean(viewing)} onClose={() => setViewing(null)} title="Report details" description={viewing ? `Report #${viewing.id}` : undefined} size="sm">
        {viewing && <div className="space-y-3 text-sm text-ink">
          <p><strong>Reporter:</strong> {viewing.reporter?.full_name ?? 'Unknown'}</p>
          <p><strong>Record:</strong> {viewing.reportable_type} #{viewing.reportable_id}</p>
          <p><strong>Reason:</strong> {viewing.reason_label}</p>
          <p className="whitespace-pre-wrap"><strong>Explanation:</strong> {viewing.details}</p>
          <p><strong>Status:</strong> {viewing.status_label}</p>
          {viewing.suspension_review && (
            <p><strong>Provider reports:</strong> {viewing.suspension_review.reporting_clients} of {viewing.suspension_review.completed_clients} completed clients reported.
              {viewing.suspension_review.eligible && ' Suspension review eligible; an administrator must decide.'}
            </p>
          )}
          {viewing.handled_by_user?.full_name && <p><strong>Decision by:</strong> {viewing.handled_by_user.full_name}</p>}
          {viewing.handling_notes && <p className="whitespace-pre-wrap"><strong>Admin notes:</strong> {viewing.handling_notes}</p>}
        </div>}
      </Modal>

      <ConfirmDialog
        open={Boolean(pendingDecision)}
        onClose={() => { setPendingDecision(null); setHandlingNotes(''); setReasonCategory(''); resolveMutation.reset(); }}
        onConfirm={() => resolveMutation.mutate({ id: pendingDecision.report.id, status: pendingDecision.decision, reason_category: reasonCategory, ...(reasonCategory === 'other' ? { handling_notes: handlingNotes.trim() } : {}) })}
        title={pendingDecision?.decision === 'reviewing' ? 'Acknowledge this report?' : pendingDecision?.decision === 'resolved' ? 'Resolve this report?' : 'Dismiss this report?'}
        description={pendingDecision ? `${pendingDecision.report.reason_label} · ${pendingDecision.report.reportable_type} #${pendingDecision.report.reportable_id}` : undefined}
        confirmLabel={pendingDecision?.decision === 'reviewing' ? 'Mark under review' : pendingDecision?.decision === 'resolved' ? 'Resolve report' : 'Dismiss report'}
        disabled={!reasonCategory || (reasonCategory === 'other' && handlingNotes.trim().length < 10)}
        loading={resolveMutation.isPending}
        error={resolveMutation.error?.message}
      >
        <DecisionReasonFields category={reasonCategory} onCategory={setReasonCategory} reason={handlingNotes} onReason={setHandlingNotes} maxLength={2000} />
        <p className="mt-2 text-xs text-ink-muted">The reporter receives only the updated status, not these internal notes.</p>
      </ConfirmDialog>

      <ConfirmDialog
        open={Boolean(pendingDelete)}
        onClose={() => {
          setPendingDelete(null);
          deleteMutation.reset();
        }}
        onConfirm={() => deleteMutation.mutate(pendingDelete.id)}
        title="Delete this report?"
        description={pendingDelete ? `${pendingDelete.reason_label} - by ${pendingDelete.reporter?.full_name ?? 'unknown'}` : undefined}
        confirmLabel="Delete report"
        tone="danger"
        loading={deleteMutation.isPending}
        error={deleteMutation.error?.message}
      >
        <p className="text-sm text-ink-muted">
          It leaves the queue but stays on record in the trash and the audit log. Use Dismiss instead if
          the report was reviewed and simply needs no action.
        </p>
      </ConfirmDialog>
    </Card>
  );
}
