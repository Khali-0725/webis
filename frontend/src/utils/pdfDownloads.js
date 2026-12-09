/** Collects pdf downloads helpers so screens can reuse the same behavior. */

import { jsPDF } from 'jspdf';
import { formatAuditTimestamp } from './auditTimestamp.js';

const LEFT = 16;
const RIGHT = 194;
const BOTTOM = 279;
const LINE = 5;

/**
 * Handles pdf value for pdf downloads. Receives value.
 */
const pdfValue = (value) => String(value ?? '—')
  .replaceAll('₱', 'PHP ')
  .replace(/[—–·]/g, '-');

/**
 * Handles amount for pdf downloads. Receives value.
 */
const amount = (value) => `PHP ${Number(value || 0).toLocaleString('en-PH', {
  minimumFractionDigits: 2,
  maximumFractionDigits: 2,
})}`;

/**
 * Draws a report title and subtitle and returns the position where the table can begin.
 */
function heading(doc, title, subtitle, right = RIGHT) {
  doc.setFont('helvetica', 'bold');
  doc.setFontSize(16);
  doc.text(title, LEFT, 20);
  doc.setFont('helvetica', 'normal');
  doc.setFontSize(10);
  doc.text(doc.splitTextToSize(pdfValue(subtitle), right - LEFT), LEFT, 28);
  doc.setDrawColor(190, 201, 219);
  doc.line(LEFT, 35, right, 35);
  return 43;
}

/**
 * Wraps each cell to its column width and draws the row at the supplied vertical position.
 * Starts a new page if the row will not fit. Returns the position below the drawn row.
 */
function row(doc, cells, widths, y, header = false, { right = RIGHT, bottom = BOTTOM } = {}) {
  doc.setFont('helvetica', header ? 'bold' : 'normal');
  doc.setFontSize(9);
  const lines = cells.map((cell, index) => doc.splitTextToSize(pdfValue(cell), widths[index] - 6));
  const height = Math.max(...lines.map((part) => part.length)) * LINE + 6;
  if (y + height > bottom) {
    doc.addPage();
    y = 18;
  }
  return drawWrappedRow(doc, lines, widths, y, height, header, right);
}

function drawWrappedRow(doc, lines, widths, y, height, header, right) {
  if (header) {
    doc.setFillColor(238, 242, 249);
    doc.rect(LEFT, y, right - LEFT, height, 'F');
  }
  let x = LEFT;
  lines.forEach((part, index) => {
    doc.text(part, x + 3, y + 5);
    x += widths[index];
  });
  doc.setDrawColor(224, 230, 239);
  doc.line(LEFT, y + height, right, y + height);
  return y + height;
}

/**
 * Creates the receipt pdf. It builds a PDF document with jsPDF. Receives receipt, fields,
 * designation.
 */
export function createReceiptPdf(receipt, fields, designation) {
  const doc = new jsPDF();
  let y = heading(doc, 'SERBISYOLINK Payment Receipt', receipt.receipt_id || 'Payment record');
  doc.setFont('helvetica', 'bold');
  doc.setFontSize(11);
  const statusLines = doc.splitTextToSize(pdfValue(designation), RIGHT - LEFT);
  doc.text(statusLines, LEFT, y);
  y += statusLines.length * 6 + 5;
  if (receipt.status !== 'verified') {
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(9);
    doc.text('This record does not confirm that funds were received.', LEFT, y);
    y += 9;
  }
  y = row(doc, ['Field', 'Value'], [55, 123], y, true);
  for (const [label, value] of fields) {
    y = row(doc, [label, value], [55, 123], y);
  }
  return doc;
}

/** Builds a paginated provider audit report, including descriptions that span pages. */
export function createProviderAuditPdf(logs, from, to) {
  const doc = new jsPDF({ orientation: 'landscape' });
  const right = doc.internal.pageSize.getWidth() - LEFT;
  const bottom = doc.internal.pageSize.getHeight() - 18;
  const widths = [39, 24, 56, right - LEFT - 141, 22];
  const headers = ['Date', 'Time', 'Action', 'Details', 'Status'];
  const subtitle = `Activity dates: ${from} to ${to} (Philippine time)`;
  const startTable = () => row(doc, headers, widths,
    heading(doc, 'SERBISYOLINK | Provider Audit Logs', subtitle, right), true, { right, bottom });
  const tableStart = startTable();
  const freshPageCapacity = Math.floor((bottom - tableStart - 6) / LINE);
  let y = tableStart;

  for (const log of logs) {
    const { date, time } = formatAuditTimestamp(log.created_at);
    const cells = [date, time, log.action_label ?? log.action, log.details || '—', log.status];
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(9);
    const lines = cells.map((cell, index) => doc.splitTextToSize(pdfValue(cell), widths[index] - 6));
    const lineCount = Math.max(...lines.map((cell) => cell.length));
    const remainingCapacity = Math.floor((bottom - y - 6) / LINE);
    if (remainingCapacity < Math.min(lineCount, freshPageCapacity)) {
      doc.addPage();
      y = startTable();
    }
    doc.setFont('helvetica', 'normal');

    for (let start = 0; start < lineCount; start += freshPageCapacity) {
      if (start > 0) {
        doc.addPage();
        y = startTable();
        doc.setFont('helvetica', 'normal');
      }
      const end = Math.min(start + freshPageCapacity, lineCount);
      y = drawWrappedRow(doc, lines.map((cell) => cell.slice(start, end)),
        widths, y, (end - start) * LINE + 6, false, right);
    }
  }

  const pageCount = doc.getNumberOfPages();
  for (let page = 1; page <= pageCount; page += 1) {
    doc.setPage(page);
    doc.setFontSize(8);
    doc.text(`${page} / ${pageCount}`, right, bottom + 8, { align: 'right' });
  }
  return doc;
}

/**
 * Creates the earnings pdf. It builds a PDF document with jsPDF. Receives summary,
 * transactions, from, to.
 */
export function createEarningsPdf(summary, transactions, from, to) {
  const doc = new jsPDF();
  let y = heading(doc, 'SERBISYOLINK Earnings Report', `${summary.provider_name} | ${from || 'All dates'} to ${to || 'Present'}`);
  y = row(doc, ['Summary', 'Amount'], [89, 89], y, true);
  for (const [label, value] of [
    ['Confirmed earnings', summary.total_earnings],
    ['Pending / unverified', summary.pending_amount],
    ['Rejected', summary.rejected_amount],
    ['Refunded', summary.refunded_amount],
  ]) {
    y = row(doc, [label, amount(value)], [89, 89], y);
  }
  y += 8;
  const widths = [32, 70, 41, 35];
  const tableHeader = ['Booking', 'Service', 'Verified', 'Amount'];
  y = row(doc, tableHeader, widths, y, true);
  for (const transaction of transactions) {
    const verified = transaction.verified_at
      ? new Date(transaction.verified_at).toLocaleDateString('en-PH')
      : '—';
    const cells = [transaction.booking_code, transaction.service, verified, amount(transaction.amount)];
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(9);
    const rowHeight = Math.max(...cells.map((cell, index) => doc.splitTextToSize(pdfValue(cell), widths[index] - 6).length)) * LINE + 6;
    if (y + rowHeight > BOTTOM) {
      doc.addPage();
      y = row(doc, tableHeader, widths, 18, true);
    }
    y = row(doc, cells, widths, y);
  }
  if (transactions.length === 0) {
    row(doc, ['No confirmed transactions in this period.', '', '', ''], widths, y);
  }
  return doc;
}

/**
 * Builds a landscape Booking Records PDF from the rows already returned by the booking API.
 * Includes the approved date range and the Philippine report date. Long values wrap inside their
 * columns, and each page has column headings and a page number. Returns the jsPDF document.
 */
export function createBookingRecordsPdf(bookings, from, to) {
  const doc = new jsPDF({ orientation: 'landscape' });
  const layout = { right: doc.internal.pageSize.getWidth() - LEFT, bottom: doc.internal.pageSize.getHeight() - 18 };
  const widths = [28, 43, 43, 46, 27, 27, 25, 26];
  const headers = ['Booking ID', 'Client Name', 'Provider Name', 'Category / Service', 'Booking Date', 'Booking Time', 'Booking Status', 'Payment Status'];
  const generated = new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeZone: 'Asia/Manila' }).format(new Date());
  const subtitle = 'Scheduled dates: ' + from + ' to ' + to + '  |  Generated: ' + generated;
  let y = row(doc, headers, widths, heading(doc, 'SERBISYOLINK | Booking Records', subtitle, layout.right), true, layout);

  for (const booking of bookings) {
    const time = [booking.scheduled_start_time, booking.scheduled_end_time].filter(Boolean).map((value) => value.slice(0, 5)).join(' - ');
    const cells = [
      booking.booking_code ?? '#' + booking.id,
      booking.client?.full_name,
      booking.provider_name || booking.provider?.business_name,
      [booking.service?.category?.name, booking.service?.title].filter(Boolean).join('\n') || '—',
      booking.scheduled_date,
      time || '—',
      booking.status_label ?? booking.status,
      booking.payment_status_label,
    ];
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(9);
    const height = Math.max(...cells.map((cell, index) => doc.splitTextToSize(pdfValue(cell), widths[index] - 6).length)) * LINE + 6;
    if (y + height > layout.bottom) {
      doc.addPage();
      y = row(doc, headers, widths, 18, true, layout);
    }
    y = row(doc, cells, widths, y, false, layout);
  }

  const pageCount = doc.getNumberOfPages();
  for (let page = 1; page <= pageCount; page += 1) {
    doc.setPage(page);
    doc.setFontSize(8);
    doc.text(String(page) + ' / ' + pageCount, layout.right, layout.bottom + 8, { align: 'right' });
  }
  return doc;
}
