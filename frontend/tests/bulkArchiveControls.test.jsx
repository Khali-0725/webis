/** Exercises the bulk archive controls behavior with Vitest and local fixtures or mocked dependencies. */

import { useState } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { BulkArchiveControls } from '@/components/ui/BulkArchiveControls';
import { bulkArchiveApi } from '@/services/api/admin/bulkArchiveApi';

vi.mock('@/services/api/admin/bulkArchiveApi', () => ({
  bulkArchiveApi: { archive: vi.fn().mockResolvedValue({ archived_count: 2 }) },
}));

/**
 * Renders the harness component.
 */
function Harness() {
  const [selectedIds, setSelectedIds] = useState([]);
  return <BulkArchiveControls
    resource="services"
    rows={[{ id: 1 }, { id: 2 }, { id: 3, deleted_at: '2026-10-08T00:00:00Z' }]}
    selectedIds={selectedIds}
    onSelectionChange={setSelectedIds}
    onArchived={() => {}}
  />;
}

describe('admin bulk archive selection', () => {
  it('only archives eligible selected rows after confirmation', async () => {
    bulkArchiveApi.archive.mockClear();
    const user = userEvent.setup();
    render(<Harness />);
    expect(screen.getByRole('status')).toHaveTextContent('0 selected');
    expect(screen.getByRole('button', { name: 'Archive selected (0)' })).toBeDisabled();

    await user.click(screen.getByRole('checkbox', { name: 'Select all visible records' }));
    const archive = screen.getByRole('button', { name: 'Archive selected (2)' });
    expect(screen.getByRole('status')).toHaveTextContent('2 selected');
    expect(archive.textContent).toBe('');
    expect(archive.querySelector('svg')).toBeInTheDocument();
    expect(archive).not.toHaveClass('bg-red-600');
    await user.click(archive);
    expect(bulkArchiveApi.archive).not.toHaveBeenCalled();

    await user.click(screen.getByRole('button', { name: 'Archive selected', exact: true }));
    await waitFor(() => expect(bulkArchiveApi.archive).toHaveBeenCalledWith('services', [1, 2], ''));
    expect(screen.getByRole('status')).toHaveTextContent('0 selected');
  });
});
