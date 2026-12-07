/** Implements the receipt screen and connects its controls to the relevant data and actions. */

import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { LoadingState, ErrorState } from '@/components/ui/States';
import { paymentApi } from '@/services/api/paymentApi';
import { createReceiptPdf } from '@/utils/pdfDownloads';

/**
 * Handles display for receipt. Receives value.
 */
const display = (value) => value || '—';
/**
 * Handles money for receipt. Receives value.
 */
const money = (value) => value == null ? '—' : `₱${Number(value).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
/**
 * Handles date for receipt. Receives value.
 */
const date = (value) => value ? new Date(value).toLocaleString('en-PH', { timeZone: 'Asia/Manila' }) : '—';

/**
 * Renders the receipt screen. It calls paymentApi.receipt, reads cached query results and their
 * loading or error state, creates a temporary browser URL for a file.
 */
export default function ReceiptPage() {
  const { id } = useParams();
  const [pdfUrl, setPdfUrl] = useState(null);
  useEffect(() => () => {
    if (pdfUrl) URL.revokeObjectURL(pdfUrl);
  }, [pdfUrl]);
  const { data: receipt, isPending, isError, error, refetch } = useQuery({
    queryKey: ['payment-receipt', id],
    /**
     * Loads the data associated with this query key. It calls paymentApi.receipt.
     */
    queryFn: () => paymentApi.receipt(id),
  });

  if (isPending) return <LoadingState label="Loading receipt…" />;
  if (isError) return <ErrorState description={error?.message} onRetry={() => refetch()} />;

  const designation = receipt.status === 'verified'
    ? 'Verified Payment'
    : receipt.status === 'proof_submitted'
      ? 'Payment Submitted — Not Yet Verified'
      : receipt.status === 'rejected'
        ? 'Payment Proof Rejected'
        : 'Payment Not Yet Verified';
  const fields = [
    ['Receipt identifier', receipt.receipt_id],
    ['Booking reference', receipt.booking_code],
    ['Service', receipt.service],
    ['Provider', receipt.provider],
    ['Client', receipt.client],
    ['Amount due', money(receipt.amount_due)],
    ['Amount declared paid', money(receipt.amount_declared_paid)],
    ['Payment reference', receipt.reference_number],
    ['Payment date', date(receipt.payment_date)],
    ['Submitted at', date(receipt.submitted_at)],
    ['Payment method', receipt.payment_method],
    ['Verified at', date(receipt.verified_at)],
  ];

  /**
   * Handles download for receipt. It creates a temporary browser URL for a file.
   */
  const download = () => {
    const filename = String(receipt.receipt_id || 'SERBISYOLINK-receipt').replace(/[^a-zA-Z0-9_-]/g, '-');
    const blob = createReceiptPdf(receipt, fields, designation).output('blob');
    const url = URL.createObjectURL(blob);
    setPdfUrl(url);
    const link = document.createElement('a');
    link.href = url;
    link.download = `${filename}.pdf`;
    document.body.append(link);
    link.click();
    link.remove();
  };

  return (
    <div className="mx-auto max-w-2xl">
      <div className="mb-4 flex flex-wrap gap-2">
        <Link to={`/client/bookings/${id}`}><Button variant="outline">Back to booking</Button></Link>
        <Button onClick={download}>Download PDF</Button>
        {pdfUrl && <a href={pdfUrl} target="_blank" rel="noreferrer" className="self-center text-sm font-semibold text-brand hover:underline">Open PDF</a>}
      </div>
      <Card>
        <div className="border-b border-line pb-5">
          <p className="font-display text-2xl font-bold text-navy-800">SERBISYOLINK</p>
          <p className="text-sm text-ink-muted">Booking payment record</p>
          <h1 className="mt-4 text-xl font-semibold text-ink">{designation}</h1>
          {receipt.status !== 'verified' && <p className="mt-1 text-sm text-ink-muted">This record does not confirm that funds were received.</p>}
        </div>
        <dl className="divide-y divide-line text-sm">
          {fields.map(([label, value]) => (
            <div key={label} className="grid grid-cols-2 gap-3 py-3">
              <dt className="text-ink-muted">{label}</dt><dd className="break-words font-medium text-ink">{display(value)}</dd>
            </div>
          ))}
        </dl>
        <p className="mt-5 text-xs text-ink-muted">Generated {date(new Date().toISOString())} · SERBISYOLINK, Tanza, Cavite</p>
      </Card>
    </div>
  );
}
