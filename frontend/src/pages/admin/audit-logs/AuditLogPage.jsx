/** Implements the audit log screen and connects its controls to the relevant data and actions. */

import { ResponsiveTable } from '@/components/ui/ResponsiveTable';
import { useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { Card } from '@/components/ui/Card';
import { Input } from '@/components/ui/Input';
import { Pagination } from '@/components/ui/Pagination';
import { LoadingState, ErrorState, EmptyState } from '@/components/ui/States';
import { auditLogApi } from '@/services/api/admin/auditLogApi';
import { queryKeys } from '@/services/api/queryClient';
import { Button } from '@/components/ui/Button';
import { useAuth } from '@/hooks/useAuth';
import { ROLES } from '@/constants';
import { exportRowsToPdf } from '@/utils/exportPdf';

/**
 * Renders the audit log screen. It calls auditLogApi.list and auditLogApi.export, reads cached
 * query results and their loading or error state, uses a timer.
 */
export default function AuditLogPage() {
  const [searchParams] = useSearchParams();
  const provider = useAuth().role === ROLES.PROVIDER;
  const userId = provider ? null : searchParams.get('user_id');
  const [action, setAction] = useState('');
  const [page, setPage] = useState(1);
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [exporting, setExporting] = useState(null);
  const [exportError, setExportError] = useState('');
  const rangeInvalid = Boolean(from && to && from > to);
  const filters = { ...(action ? { action } : {}), ...(userId ? { user_id: userId } : {}), ...(from ? { from } : {}), ...(to ? { to } : {}) };
  const params = { ...filters, page };

  /**
   * Handles download for audit log. It calls auditLogApi.list and auditLogApi.export, uses a
   * timer, creates a temporary browser URL for a file. Receives format.
   */
  async function download(format) {
    setExporting(format);
    setExportError('');
    try {
      if (format === 'pdf') {
        const rows = [];
        let exportPage = 1;
        let lastPage;
        do {
          const result = await auditLogApi.list({ ...filters, per_page: 100, page: exportPage }, provider);
          rows.push(...result.items);
          lastPage = result.meta?.last_page ?? 1;
          exportPage += 1;
        } while (exportPage <= lastPage);
        exportRowsToPdf({
          filename: 'serbisyolink-audit-logs.pdf',
          title: 'SERBISYOLINK Audit Logs',
          columns: [
            { label: 'When (Philippine time)', width: 60, value: (entry) => new Date(entry.created_at).toLocaleString('en-PH', { timeZone: 'Asia/Manila' }) },
            { label: 'Actor', width: 55, value: (entry) => entry.actor?.full_name ?? 'System' },
            { label: 'Action', width: 65, value: (entry) => entry.action },
            { label: 'Subject', width: 75, value: (entry) => entry.auditable_type ? entry.auditable_type + ' #' + entry.auditable_id : '—' },
          ],
          rows,
        });
        return;
      }
      const file = await auditLogApi.export(filters, provider);
      const url = URL.createObjectURL(file);
      const link = document.createElement('a');
      link.href = url;
      link.download = 'serbisyolink-audit-logs.csv';
      link.click();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (error) {
      setExportError(error.message ?? 'Could not export audit records.');
    } finally {
      setExporting(null);
    }
  }

  const { data, isPending, isError, error, refetch } = useQuery({
    queryKey: queryKeys.admin.auditLogs({ ...params, provider }),
    /**
     * Loads the data associated with this query key. It calls auditLogApi.list.
     */
    queryFn: () => auditLogApi.list(params, provider),
    enabled: !rangeInvalid,
  });

  const logs = data?.items ?? [];

  return (
    <Card title={provider ? 'Audit Logs' : userId ? 'Account history' : 'Audit Logs'} action={(
      <div className="flex flex-wrap gap-2">
        {!provider && <Button size="sm" variant="outline" onClick={() => download('pdf')} loading={exporting === 'pdf'} disabled={Boolean(exporting) || !from || !to || rangeInvalid}>Export PDF</Button>}
        <Button size="sm" onClick={() => download('csv')} loading={exporting === 'csv'} disabled={Boolean(exporting) || !from || !to || rangeInvalid}>Export CSV</Button>
      </div>
    )}>
      {userId && <Link to="/admin/users" className="mb-3 inline-block text-sm text-brand hover:underline">Back to users</Link>}
      <div className="mb-4 grid gap-3 sm:grid-cols-3">
        <Input
          label={provider ? "Search logs" : "Action"}
          placeholder={provider ? "Search by action or booking code" : "Filter by action"}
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
                <th className="py-2 pr-4 font-medium">{provider ? "Date & Time" : "When"}</th>
                {!provider && <th className="py-2 pr-4 font-medium">Actor</th>}
                <th className="py-2 pr-4 font-medium">Action</th>
                <th className="py-2 font-medium">{provider ? "Details" : "Subject"}</th>
                {provider && <th className="py-2 font-medium">Status</th>}
                {userId && <th className="py-2 font-medium">Decision details</th>}
              </tr>
            </thead>
            <tbody className="divide-y divide-line">
              {logs.map((l) => (
                <tr key={l.id}>
                  <td className="py-3 pr-4 text-ink-muted">{new Date(l.created_at).toLocaleString('en-PH', { timeZone: 'Asia/Manila' })}</td>
                  {!provider && <td className="py-3 pr-4 text-ink">{l.actor?.full_name ?? "System"}</td>}
                  <td className="py-3 pr-4 text-ink-muted">{l.action_label ?? l.action}</td>
                  <td className="py-3 text-ink-muted">
                    {provider ? l.details || "—" : l.auditable_type ? l.auditable_type + " #" + l.auditable_id : "—"}
                  </td>
                  {provider && <td className="py-3 text-ink-muted">{l.status}</td>}
                  {userId && (
                    <td className="py-3 text-xs text-ink-muted">
                      {l.metadata?.basis && <p>Basis: {l.metadata.basis}</p>}
                      {l.metadata?.reason && <p>Reason: {l.metadata.reason}</p>}
                      {l.metadata?.reason_category && <p>Category: {l.metadata.reason_category}</p>}
                      {l.metadata?.starts_at && <p>Start: {new Date(l.metadata.starts_at).toLocaleString('en-PH', { timeZone: 'Asia/Manila' })}</p>}
                      {l.metadata?.ends_at && <p>End: {new Date(l.metadata.ends_at).toLocaleString('en-PH', { timeZone: 'Asia/Manila' })}</p>}
                      {l.metadata?.scheduled_end && <p>Expired: {new Date(l.metadata.scheduled_end).toLocaleString('en-PH', { timeZone: 'Asia/Manila' })}</p>}
                    </td>
                  )}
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
