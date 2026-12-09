import { expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import AuditLogPage from '@/pages/admin/audit-logs/AuditLogPage';
import { auditLogApi } from '@/services/api/admin/auditLogApi';
import { createProviderAuditPdf } from '@/utils/pdfDownloads';
import { renderWithProviders } from './utils';

vi.mock('@/services/api/admin/auditLogApi', () => ({ auditLogApi: { list: vi.fn() } }));

const entry = {
  id: 1,
  created_at: '2026-12-09T03:30:00.000000Z',
  action_label: 'Accepted booking',
  details: 'Booking WB-123',
  status: 'Success',
};

it('downloads all filtered pages as a PDF using the same date and time shown in the table', async () => {
  const save = vi.fn();
  const buildPdf = vi.spyOn(await import('@/utils/pdfDownloads'), 'createProviderAuditPdf')
    .mockImplementation((...args) => {
      const pdf = createRealPdf(...args);
      return { save: (filename) => save(filename, pdf.output()) };
    });
  const nextEntry = { ...entry, id: 2, details: 'Another audit record' };
  auditLogApi.list.mockImplementation(async ({ page }) => ({
    items: [page === 1 ? entry : nextEntry],
    meta: { page, last_page: 2 },
  }));

  try {
    renderWithProviders(<AuditLogPage />);
    expect(screen.queryByRole('button', { name: 'Export CSV' })).not.toBeInTheDocument();
    const exportButton = screen.getByRole('button', { name: 'Export PDF' });
    expect(exportButton).toBeDisabled();
    expect(await screen.findByText('December 9, 2026')).toBeInTheDocument();
    expect(screen.getByText('11:30 AM')).toBeInTheDocument();

    fireEvent.change(screen.getByLabelText('Search logs'), { target: { value: 'booking' } });
    fireEvent.change(screen.getByLabelText('Start Date'), { target: { value: '2026-12-09' } });
    fireEvent.change(screen.getByLabelText('End Date'), { target: { value: '2026-12-09' } });
    fireEvent.click(exportButton);
    await waitFor(() => expect(save).toHaveBeenCalledOnce());

    const filters = { action: 'booking', from: '2026-12-09', to: '2026-12-09', per_page: 100 };
    expect(auditLogApi.list).toHaveBeenCalledWith({ ...filters, page: 1 });
    expect(auditLogApi.list).toHaveBeenCalledWith({ ...filters, page: 2 });
    const [filename, pdf] = save.mock.calls[0];
    expect(filename).toBe('serbisyolink-provider-audit-logs.pdf');
    for (const text of ['%PDF-', 'December 9, 2026', '11:30 AM', 'Accepted booking', 'Booking WB-123', 'Another audit record', 'Success']) {
      expect(pdf).toContain(text);
    }
  } finally {
    buildPdf.mockRestore();
  }
});

const createRealPdf = createProviderAuditPdf;

it('repeats headers and page numbers and preserves the end of a long description', () => {
  const doc = createProviderAuditPdf([
    { ...entry, details: 'A long explanation with additional context. '.repeat(150) + '\nFinal detail marker.' },
    { ...entry, details: 'Next audit record' },
  ], '2026-12-09', '2026-12-09');
  const pages = doc.getNumberOfPages();
  const pdf = doc.output();

  expect(pages).toBeGreaterThan(1);
  expect(pdf.match(/\(Details\)/g)).toHaveLength(pages);
  expect(pdf).toContain(`(${pages} / ${pages})`);
  expect(pdf).toContain('Final detail marker.');
  expect(pdf).toContain('Next audit record');
});
