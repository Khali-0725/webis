/** Exercises the booking records pdf behavior with Vitest and local fixtures or mocked dependencies. */

import { expect, it } from 'vitest';
import { createBookingRecordsPdf } from '@/utils/pdfDownloads';

it('renders a Booking Records PDF with the selected dates and payment status', () => {
  const pdf = createBookingRecordsPdf([{
    id: 12,
    booking_code: 'BK-012',
    client: { full_name: 'Maria D.' },
    provider_name: 'Provider A',
    service: { title: 'Home cleaning' },
    scheduled_date: '2026-12-08',
    scheduled_start_time: '14:32:00',
    scheduled_end_time: '15:32:00',
    status_label: 'Accepted',
    payment_status_label: 'Verified',
  }], '2026-12-06', '2026-12-09').output();

  for (const text of ['%PDF-', 'SERBISYOLINK | Booking Records', '2026-12-06', '2026-12-09',
    'BK-012', 'Maria D.', 'Provider A', 'Home cleaning', '14:32', 'Accepted', 'Verified']) {
    expect(pdf).toContain(text);
  }
});

it('repeats headers and numbers pages while wrapping long booking text', () => {
  const bookings = Array.from({ length: 36 }, (_, index) => ({
    id: index + 1,
    booking_code: 'BK-LONG-' + (index + 1),
    client: { full_name: 'Maria Alejandra del Rosario Villanueva Santos' },
    provider_name: 'Juan Antonio De Los Reyes Dela Cruz',
    service: { title: 'Residential plumbing inspection with preventive maintenance', category: { name: 'Home maintenance' } },
    scheduled_date: '2026-12-08',
    scheduled_start_time: '14:32:00',
    status_label: 'Accepted',
    payment_status_label: 'Verified',
  }));

  const doc = createBookingRecordsPdf(bookings, '2026-12-06', '2026-12-09');
  const pageCount = doc.getNumberOfPages();
  const pdf = doc.output();

  expect(pageCount).toBeGreaterThan(1);
  expect(pdf.match(/\(Booking ID\)/g)).toHaveLength(pageCount);
  expect(pdf).toContain('(1 / ' + pageCount + ')');
  expect(pdf).toContain('(' + pageCount + ' / ' + pageCount + ')');
  expect(pdf).toContain('BK-LONG-36');
  expect(pdf).toContain('Generated:');
  expect(pdf).not.toContain('(Maria Alejandra del Rosario Villanueva Santos)');
});
