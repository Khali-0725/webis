/** Provides the reusable bulk archive controls component used by SERBISYOLINK screens. */

import { DecisionReasonFields } from './DecisionReasonFields';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { IconActionButton } from '@/components/ui/IconActionButton';
import { bulkArchiveApi } from '@/services/api/admin/bulkArchiveApi';

/**
 * Renders the bulk archive controls component. It calls bulkArchiveApi.archive, keeps the items
 * matching its conditions. Receives resource, rows, selectedIds, onSelectionChange, onArchived.
 */
export function BulkArchiveControls({ resource, rows, selectedIds, onSelectionChange, onArchived }) {
  const [confirmOpen, setConfirmOpen] = useState(false);
  const [reason, setReason] = useState('');
  const [reasonCategory, setReasonCategory] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(null);
  const visibleIds = rows.filter((row) => !row.deleted_at).map((row) => row.id);
  const selectedVisible = visibleIds.filter((id) => selectedIds.includes(id));
  const allSelected = visibleIds.length > 0 && selectedVisible.length === visibleIds.length;

  /**
   * Handles submit for bulk archive controls. It calls bulkArchiveApi.archive.
   */
  const submit = async () => {
    if (resource === 'reviews' && (!reasonCategory || (reasonCategory === 'other' && reason.trim().length < 5))) {
      setError('Enter a moderation reason of at least 5 characters.');
      return;
    }
    setBusy(true);
    setError(null);
    try {
      const decision = resource === 'reviews' ? { reason_category: reasonCategory, ...(reasonCategory === 'other' ? { reason: reason.trim() } : {}) } : '';
      await bulkArchiveApi.archive(resource, selectedVisible, decision);
      onSelectionChange([]);
      setConfirmOpen(false);
      setReason('');
      setReasonCategory('');
      onArchived(selectedVisible.length);
    } catch (err) {
      setError(err?.message ?? 'Could not archive the selected records.');
    } finally {
      setBusy(false);
    }
  };

  if (visibleIds.length === 0) return null;

  return (
    <div className="mb-3 flex flex-wrap items-center gap-3 print:hidden">
      <label className="inline-flex min-h-10 items-center gap-2 text-sm text-ink">
        <input
          type="checkbox"
          aria-label="Select all visible records"
          checked={allSelected}
          onChange={(event) => onSelectionChange(event.target.checked
            ? [...new Set([...selectedIds, ...visibleIds])]
            : selectedIds.filter((id) => !visibleIds.includes(id)))}
        />
        Select all on this page
      </label>
      <div className="inline-flex min-h-10 items-center gap-2 border-l border-line pl-3">
        <span role="status" className="text-sm text-ink-muted">{selectedVisible.length} selected</span>
        <IconActionButton icon="archive" label={`Archive selected (${selectedVisible.length})`} disabled={selectedVisible.length === 0} onClick={() => setConfirmOpen(true)} />
      </div>
      <ConfirmDialog
        open={confirmOpen}
        onClose={() => { setConfirmOpen(false); setError(null); }}
        onConfirm={submit}
        title={`Archive ${selectedVisible.length} selected record${selectedVisible.length === 1 ? '' : 's'}?`}
        description="The selected records leave active lists and can be restored from Trash."
        confirmLabel="Archive selected"
        tone="primary"
        loading={busy}
        error={error}
      >
        {resource === 'reviews' && <DecisionReasonFields category={reasonCategory} onCategory={setReasonCategory} reason={reason} onReason={setReason} maxLength={500} />}
      </ConfirmDialog>
    </div>
  );
}
