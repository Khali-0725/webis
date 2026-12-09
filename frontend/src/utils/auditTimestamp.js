const manilaDate = new Intl.DateTimeFormat('en-US', { dateStyle: 'long', timeZone: 'Asia/Manila' });
const manilaTime = new Intl.DateTimeFormat('en-US', {
  hour: 'numeric',
  minute: '2-digit',
  hour12: true,
  timeZone: 'Asia/Manila',
});

export function formatAuditTimestamp(timestamp) {
  const instant = timestamp ? new Date(timestamp) : null;
  if (!instant || Number.isNaN(instant.getTime())) return { date: '—', time: '—' };

  return { date: manilaDate.format(instant), time: manilaTime.format(instant) };
}
