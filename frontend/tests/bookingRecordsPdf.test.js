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
