/** Exercises the admin booking filters behavior with Vitest and local fixtures or mocked dependencies. */

import { createBookingRecordsPdf } from '@/utils/pdfDownloads';
import { expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import AdminBookingListPage from '@/pages/admin/bookings/BookingListPage';
import { bookingApi } from '@/services/api/bookingApi';
import { publicApi } from '@/services/api/publicApi';
import { providerApi } from '@/services/api/admin/providerApi';
import { renderWithProviders } from './utils';

vi.mock('@/utils/pdfDownloads', () => ({ createBookingRecordsPdf: vi.fn() }));
vi.mock('@/services/api/bookingApi', () => ({ bookingApi: { list: vi.fn(), restore: vi.fn(), remove: vi.fn() } }));
vi.mock('@/services/api/publicApi', () => ({ publicApi: { listCategories: vi.fn() } }));
vi.mock('@/services/api/admin/providerApi', () => ({ providerApi: { list: vi.fn() } }));

it('keeps booking search and filters in one responsive toolbar', async () => {
  bookingApi.list.mockResolvedValue({ items: [], meta: { total: 0 } });
  publicApi.listCategories.mockResolvedValue([]);
  providerApi.list.mockResolvedValue({ items: [] });
  renderWithProviders(<AdminBookingListPage />);

  const toolbar = await screen.findByTestId('admin-filter-toolbar');
  expect(within(toolbar).getByRole('textbox', { name: 'Search providers' })).toBeInTheDocument();
  expect(within(toolbar).getByRole('combobox', { name: 'Filter by provider' })).toBeInTheDocument();
  expect(within(toolbar).getByRole('combobox', { name: 'Filter by category' })).toBeInTheDocument();
  expect(within(toolbar).getByRole('combobox', { name: 'Filter by status' })).toBeInTheDocument();
  expect(within(toolbar).getByRole('combobox', { name: 'Date range' })).toBeInTheDocument();
  expect(within(toolbar).getByRole('combobox', { name: 'Sort records' })).toBeInTheDocument();
  fireEvent.change(within(toolbar).getByRole('combobox', { name: 'Date range' }), { target: { value: 'custom' } });
  expect(within(toolbar).getByLabelText('Scheduled from')).toBeInTheDocument();
  expect(within(toolbar).getByLabelText('Scheduled through')).toBeInTheDocument();
});

it('exports every page in the reviewed scheduled range using the active filters', async () => {
  const first = { id: 1, booking_code: 'BK-001', scheduled_date: '2026-12-06' };
  const second = { id: 2, booking_code: 'BK-002', scheduled_date: '2026-12-08' };
  const save = vi.fn();
  createBookingRecordsPdf.mockReturnValue({ save });
  bookingApi.list.mockImplementation(async (params) => {
    if (!params.start_date) return { items: [], meta: { total: 0 } };
    return { items: [params.page === 1 ? first : second], meta: { last_page: 2 } };
  });
  publicApi.listCategories.mockResolvedValue([]);
  providerApi.list.mockResolvedValue({ items: [] });
  renderWithProviders(<AdminBookingListPage />);

  fireEvent.change(await screen.findByRole('combobox', { name: 'Filter by status' }), { target: { value: 'accepted' } });
  fireEvent.click(screen.getByRole('button', { name: 'Export PDF' }));
  fireEvent.change(screen.getByLabelText(/Start Date/), { target: { value: '2026-12-06' } });
  fireEvent.change(screen.getByLabelText(/End Date/), { target: { value: '2026-12-08' } });
  fireEvent.click(screen.getByRole('button', { name: 'Download PDF' }));

  await waitFor(() => expect(createBookingRecordsPdf).toHaveBeenCalledWith([first, second], '2026-12-06', '2026-12-08'));
  expect(bookingApi.list).toHaveBeenCalledWith(expect.objectContaining({
    status: 'accepted', start_date: '2026-12-06', end_date: '2026-12-08', page: 2,
  }));
  expect(save).toHaveBeenCalledWith('serbisyolink-booking-records.pdf');
});
