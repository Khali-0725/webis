/** Implements the audit log screen and connects its controls to the relevant data and actions. */

import { ResponsiveTable } from '@/components/ui/ResponsiveTable';
import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Card } from '@/components/ui/Card';
import { Input } from '@/components/ui/Input';
import { Pagination } from '@/components/ui/Pagination';
import { LoadingState, ErrorState, EmptyState } from '@/components/ui/States';
import { auditLogApi } from '@/services/api/admin/auditLogApi';
import { queryKeys } from '@/services/api/queryClient';
import { Button } from '@/components/ui/Button';

/**
 * Renders the audit log screen. It calls auditLogApi.list and auditLogApi.export, reads cached
 * query results and their loading or error state, uses a timer.
 */
export default function AuditLogPage() {
  const [action, setAction] = useState('');
  const [page, setPage] = useState(1);
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [exporting, setExporting] = useState(false);
  const [exportError, setExportError] = useState('');
  const rangeInvalid = Boolean(from && to && from > to);
  const filters = { ...(action ? { action } : {}), ...(from ? { from } : {}), ...(to ? { to } : {}) };
  const params = { ...filters, page };

  /**
   * Handles download for audit log. It calls auditLogApi.list and auditLogApi.export, uses a
   * timer, creates a temporary browser URL for a file.
   */
  async function download() {
    setExporting(true);
    setExportError('');
    try {
      const file = await auditLogApi.export(filters);
      const url = URL.createObjectURL(file);
      const link = document.createElement('a');
      link.href = url;
      link.download = 'serbisyolink-audit-logs.csv';
      link.click();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (error) {
      setExportError(error.message ?? 'Could not export audit records.');
    } finally {
      setExporting(false);
    }
  }

  const { data, isPending, isError, error, refetch } = useQuery({
    queryKey: queryKeys.admin.auditLogs(params),
    /**
     * Loads the data associated with this query key. It calls auditLogApi.list.
     */
    queryFn: () => auditLogApi.list(params),
    enabled: !rangeInvalid,
  });

  const logs = data?.items ?? [];

  return (
    <Card title="Audit Logs" action={(
      <div className="flex flex-wrap gap-2">
        <Button size="sm" onClick={download} loading={exporting} disabled={Boolean(exporting) || !from || !to || rangeInvalid}>Export CSV</Button>
      </div>
    )}>
      <div className="mb-4 grid gap-3 sm:grid-cols-3">
        <Input
          label="Search logs"
          placeholder="Search by action or booking code"
          value={action}
          onChange={(e) => {
            setAction(e.target.value);
            setPage(1);
          }}
        />
        <Input label="Start Date" type="date" value={from} max={to || undefined} onChange={(e) => { setFrom(e.target.value); setPage(1); }} />
        <Input label="End Date" type="date" value={to} min={from || undefined} onChange={(e) => { setTo(e.target.value); setPage(1); }} />
      </div>
      <p className="mb-3 text-xs text-ink-muted">Dates use Philippine time. Choose both dates to export all matching records.</p>
      {rangeInvalid && <p role="alert" className="text-sm text-red-600">End Date must be on or after Start Date.</p>}
      {exportError && <p role="alert" className="text-sm text-red-600">{exportError}</p>}

      {!rangeInvalid && isPending && <LoadingState label="Loading audit logs…" />}
      {!rangeInvalid && isError && <ErrorState description={error?.message} onRetry={() => refetch()} />}

      {!rangeInvalid && !isPending && !isError && logs.length === 0 && (
        <EmptyState title="No matching entries" description="Try a different filter." />
      )}

      {!rangeInvalid && !isPending && !isError && logs.length > 0 && (
        <div className="overflow-x-auto">
          <ResponsiveTable className="w-full text-left text-sm">
            <thead>
              <tr className="border-b border-line text-xs uppercase tracking-wide text-ink-muted">
                <th className="py-2 pr-4 font-medium">Date & Time</th>
                <th className="py-2 pr-4 font-medium">Action</th>
                <th className="py-2 font-medium">Details</th>
                <th className="py-2 font-medium">Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-line">
              {logs.map((l) => (
                <tr key={l.id}>
                  <td className="py-3 pr-4 text-ink-muted">{new Date(l.created_at).toLocaleString('en-PH', { timeZone: 'Asia/Manila' })}</td>
                  <td className="py-3 pr-4 text-ink-muted">{l.action_label ?? l.action}</td>
                  <td className="py-3 text-ink-muted">
                    {l.details || "—"}
                  </td>
                  <td className="py-3 text-ink-muted">{l.status}</td>
                </tr>
              ))}
            </tbody>
          </ResponsiveTable>
        </div>
      )}

      <Pagination meta={data?.meta} onChange={setPage} />
    </Card>
  );
}
