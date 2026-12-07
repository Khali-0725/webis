/** Exercises the provider booking export behavior with Vitest and local fixtures or mocked dependencies. */

import { beforeEach, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import BookingListPage from '@/pages/provider/bookings/BookingListPage';
import { bookingApi } from '@/services/api/bookingApi';
import { publicApi } from '@/services/api/publicApi';
import { createBookingRecordsPdf } from '@/utils/pdfDownloads';
import { renderWithProviders } from './utils';

vi.mock('@/services/api/bookingApi', () => ({ bookingApi: { list: vi.fn() } }));
vi.mock('@/services/api/publicApi', () => ({ publicApi: { listCategories: vi.fn() } }));
vi.mock('@/utils/pdfDownloads', () => ({ createBookingRecordsPdf: vi.fn() }));

beforeEach(() => {
  vi.clearAllMocks();
  publicApi.listCategories.mockResolvedValue([]);
  bookingApi.list.mockResolvedValue({ items: [], meta: { last_page: 1 } });
});

/**
 * Opens the export.
 */
async function openExport() {
  await userEvent.setup().click(screen.getByRole('button', { name: 'Export PDF' }));
  return within(await screen.findByRole('dialog', { name: 'Export booking records' }));
}

/**
 * Selects the dates. Receives dialog, from, to.
 */
function selectDates(dialog, from, to) {
  fireEvent.change(dialog.getByLabelText(/Start Date/), { target: { value: from } });
  fireEvent.change(dialog.getByLabelText(/End Date/), { target: { value: to } });
}

it('previews the dates and saves all returned pages using the active provider filters', async () => {
  const first = { id: 1, booking_code: 'BK-001' };
  const second = { id: 2, booking_code: 'BK-002' };
  const save = vi.fn();
  createBookingRecordsPdf.mockReturnValue({ save });
  bookingApi.list.mockImplementation(async (params) => params.start_date
    ? { items: [params.page === 1 ? first : second], meta: { last_page: 2 } }
    : { items: [], meta: { last_page: 1 } });
  renderWithProviders(<BookingListPage />);
  fireEvent.change(screen.getByRole('combobox', { name: 'Status' }), { target: { value: 'accepted' } });

  const dialog = await openExport();
  const submit = dialog.getByRole('button', { name: 'Export PDF' });
  expect(submit).toBeDisabled();
  selectDates(dialog, '2026-12-06', '2026-12-08');
  expect(dialog.getByText(/Selected date range/)).toHaveTextContent('2026-12-06 to 2026-12-08');
  expect(dialog.getByRole('button', { name: 'Cancel' })).toBeEnabled();
  await userEvent.setup().click(submit);

  await waitFor(() => expect(save).toHaveBeenCalledWith('serbisyolink-booking-records.pdf'));
  expect(createBookingRecordsPdf).toHaveBeenCalledWith([first, second], '2026-12-06', '2026-12-08');
  expect(bookingApi.list).toHaveBeenCalledWith({
    status: 'accepted', sort: 'newest', start_date: '2026-12-06', end_date: '2026-12-08', per_page: 100, page: 2,
  });
});

it('rejects a reversed date range and reports empty results without downloading', async () => {
  renderWithProviders(<BookingListPage />);
  const dialog = await openExport();
  selectDates(dialog, '2026-12-08', '2026-12-06');
  expect(dialog.getByRole('alert')).toHaveTextContent('Start Date must be on or before End Date.');
  expect(dialog.getByRole('button', { name: 'Export PDF' })).toBeDisabled();
  expect(bookingApi.list).not.toHaveBeenCalledWith(expect.objectContaining({ start_date: '2026-12-08' }));

  selectDates(dialog, '2026-12-08', '2026-12-08');
  await userEvent.setup().click(dialog.getByRole('button', { name: 'Export PDF' }));
  expect(await dialog.findByText('No booking records found within the selected date range.')).toBeInTheDocument();
  expect(createBookingRecordsPdf).not.toHaveBeenCalled();
});
