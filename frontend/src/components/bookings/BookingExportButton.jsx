import { useState } from 'react';
import { useMutation } from '@tanstack/react-query';
import { Alert } from '@/components/ui/Alert';
import { Button } from '@/components/ui/Button';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Input } from '@/components/ui/Input';
import { bookingApi } from '@/services/api/bookingApi';
import { createBookingRecordsPdf } from '@/utils/pdfDownloads';

export function BookingExportButton({ filters, confirmLabel = 'Export PDF' }) {
  const [range, setRange] = useState(null);
  const exportMutation = useMutation({
    mutationFn: async (dates) => {
      const records = [];
      let page = 1;
      let lastPage;

      do {
        const result = await bookingApi.list({ ...filters, ...dates, per_page: 100, page });
        records.push(...result.items);
        lastPage = result.meta?.last_page ?? 1;
        page += 1;
      } while (page <= lastPage);

      if (!records.length) return false;

      createBookingRecordsPdf(records, dates.start_date, dates.end_date).save('serbisyolink-booking-records.pdf');
      return true;
    },
    onSuccess: (downloaded) => {
      if (downloaded) setRange(null);
    },
  });

  const hasDates = Boolean(range?.start_date && range?.end_date);
  const invalidOrder = hasDates && range.start_date > range.end_date;

  function selectDate(key, value) {
    exportMutation.reset();
    setRange({ ...range, [key]: value });
  }

  return (
    <>
      <Button size="sm" variant="outline" onClick={() => {
        exportMutation.reset();
        setRange({ start_date: filters.start_date ?? '', end_date: filters.end_date ?? '' });
      }}>
        Export PDF
      </Button>
      <ConfirmDialog
        open={Boolean(range)}
        onClose={() => setRange(null)}
        onConfirm={() => exportMutation.mutate(range)}
        title="Export booking records"
        description="Choose the scheduled dates to include. Both dates and the current booking filters apply."
        confirmLabel={confirmLabel}
        loading={exportMutation.isPending}
        disabled={!hasDates || invalidOrder}
        error={exportMutation.error?.message ?? (exportMutation.isError ? 'Could not export booking records.' : null)}
      >
        {range && (
          <div className="space-y-3">
            <div className="grid gap-3 sm:grid-cols-2">
              <Input label="Start Date" type="date" required value={range.start_date}
                disabled={exportMutation.isPending} onChange={(event) => selectDate('start_date', event.target.value)} />
              <Input label="End Date" type="date" required value={range.end_date}
                disabled={exportMutation.isPending} onChange={(event) => selectDate('end_date', event.target.value)} />
            </div>
            {invalidOrder && <Alert tone="error">Start Date must be on or before End Date.</Alert>}
            {hasDates && !invalidOrder && (
              <p className="text-sm text-ink-muted" aria-live="polite">
                Selected date range <strong>{range.start_date}</strong> to <strong>{range.end_date}</strong>
              </p>
            )}
            {exportMutation.isSuccess && exportMutation.data === false && (
              <Alert tone="warning">No booking records found within the selected date range.</Alert>
            )}
          </div>
        )}
      </ConfirmDialog>
    </>
  );
}
