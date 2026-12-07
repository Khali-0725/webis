/** Implements the booking detail screen and connects its controls to the relevant data and actions. */

import { DecisionReasonFields, PAYMENT_REASONS } from '@/components/ui/DecisionReasonFields';
import { useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { IconActionButton } from '@/components/ui/IconActionButton';
import { Alert } from '@/components/ui/Alert';
import { VerifiedBadge } from '@/components/ui/VerifiedBadge';
import { Badge, StatusBadge } from '@/components/ui/Badge';
import { Input } from '@/components/ui/Input';
import { Modal } from '@/components/ui/Modal';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Textarea } from '@/components/ui/Select';
import { StarRating } from '@/components/ui/StarRating';
import { LoadingState, ErrorState } from '@/components/ui/States';
import { LocationView } from '@/components/map/LocationView';
import { bookingApi } from '@/services/api/bookingApi';
import { conversationApi } from '@/services/api/conversationApi';
import { paymentApi } from '@/services/api/paymentApi';
import { reportApi } from '@/services/api/reportApi';
import { reviewApi } from '@/services/api/reviewApi';
import { fieldError } from '@/services/api/client';
import { queryKeys } from '@/services/api/queryClient';
import { POLL_FAST } from '@/services/realtime/echo';
import { useAuth } from '@/hooks/useAuth';
import { BOOKING_TRANSITIONS, PAYMENT_STATUS_META, REPORT_REASON_META, ROLES, SETTLEMENT_METHOD_META } from '@/constants';

/**
 * Manual QR-proof settlement (Phase 7) - one section, both audiences: the
 * client sees the provider's QR once accepted and can upload proof, the
 * provider sees the submitted proof and verifies/rejects it.
 */
function PaymentSection({ booking, isClient, isProvider, isAdmin }) {
  const queryClient = useQueryClient();
  const [referenceNumber, setReferenceNumber] = useState('');
  const [declaredAmount, setDeclaredAmount] = useState('');
  const [paidAt, setPaidAt] = useState('');
  const [proofFile, setProofFile] = useState(null);
  const [rejectReason, setRejectReason] = useState('');
  const [rejectCategory, setRejectCategory] = useState('');
  const [showRejectForm, setShowRejectForm] = useState(false);
  const [showVerifyConfirm, setShowVerifyConfirm] = useState(false);
  const [showProofPreview, setShowProofPreview] = useState(false);
  const [notice, setNotice] = useState(null);

  const { data: payment, isPending } = useQuery({
    queryKey: queryKeys.payments.forBooking(booking.id),
    /**
     * Loads the data associated with this query key. It calls paymentApi.getForBooking.
     */
    queryFn: () => paymentApi.getForBooking(booking.id),
    refetchInterval: POLL_FAST,
  });

  /**
   * Handles invalidate for booking detail. It marks related queries for refresh.
   */
  const invalidate = () => queryClient.invalidateQueries({ queryKey: queryKeys.payments.forBooking(booking.id) });

  const submitProofMutation = useMutation({
    /**
     * Runs the request or operation for this mutation. It calls paymentApi.submitProof.
     */
    mutationFn: () => paymentApi.submitProof(booking.id, {
      proof: proofFile, reference_number: referenceNumber, declared_amount: declaredAmount, paid_at: paidAt,
    }),
    /**
     * Updates the interface after the request succeeds.
     */
    onSuccess: () => {
      invalidate();
      setProofFile(null);
      setDeclaredAmount('');
      setPaidAt('');
      setNotice({ tone: 'success', message: 'Payment proof submitted. Waiting for the provider to verify it.' });
    },
    /**
     * Handles a request failure so the caller or screen can report it. Receives error.
     */
    onError: (error) => setNotice({ tone: 'error', message: error?.message ?? 'Failed to submit payment proof.' }),
  });

  const verifyMutation = useMutation({
    /**
     * Runs the request or operation for this mutation. It calls paymentApi.verify.
     */
    mutationFn: () => paymentApi.verify(payment.id),
    /**
     * Updates the interface after the request succeeds.
     */
    onSuccess: () => {
      invalidate();
      setShowVerifyConfirm(false);
      setNotice({ tone: 'success', message: isAdmin
        ? 'Payment verified. The provider can now mark this job completed.'
        : 'Payment marked as received. You can now mark this job completed.' });
    },
    /**
     * Handles a request failure so the caller or screen can report it. Receives error.
     */
    onError: (error) => setNotice({ tone: 'error', message: error?.message ?? 'Failed to verify the payment.' }),
  });

  const rejectMutation = useMutation({
    /**
     * Runs the request or operation for this mutation. It calls paymentApi.reject.
     */
    mutationFn: () => paymentApi.reject(payment.id, isAdmin ? { reason_category: rejectCategory, ...(rejectCategory === 'other' ? { reason: rejectReason.trim() } : {}) } : rejectReason),
    /**
     * Updates the interface after the request succeeds.
     */
    onSuccess: () => {
      invalidate();
      setShowRejectForm(false);
      setRejectReason('');
      setRejectCategory('');
      setNotice({ tone: 'success', message: 'Payment rejected.' });
    },
    /**
     * Handles a request failure so the caller or screen can report it. Receives error.
     */
    onError: (error) => setNotice({ tone: 'error', message: error?.message ?? 'Failed to reject the payment.' }),
  });

  if (isPending || !payment) {
    return (
      <Card title="Payment">
        <LoadingState label="Loading payment…" />
      </Card>
    );
  }

  const meta = PAYMENT_STATUS_META[payment.status] ?? { label: payment.status_label, tone: 'neutral' };
  const settlementMeta = SETTLEMENT_METHOD_META[payment.settlement_method];
  const isCash = payment.settlement_method === 'cash';

  // Cash has no proof to submit - the provider confirms straight from
  // Pending. Online still requires the client's proof first.
  const canReviewPayment = isProvider || isAdmin;
  const canConfirmReceipt = canReviewPayment && ['accepted', 'in_progress', 'completed'].includes(booking.status) && (
    (isCash && payment.status === 'pending')
    || (!isCash && payment.status === 'proof_submitted')
  );
  const canReject = canReviewPayment && !isCash && payment.status === 'proof_submitted';

  /**
   * Handles the submit proof. Receives event.
   */
  const handleSubmitProof = (event) => {
    event.preventDefault();
    setNotice(null);
    if (!proofFile) {
      setNotice({ tone: 'error', message: 'Please attach a screenshot of your payment.' });
      return;
    }
    submitProofMutation.mutate();
  };

  return (
    <Card title="Payment" action={<Badge tone={meta.tone}>{meta.label}</Badge>}>
      {notice && (
        <Alert tone={notice.tone} className="mb-4">
          {notice.message}
        </Alert>
      )}

      {isClient && <Link to={`/client/bookings/${booking.id}/receipt`} className="mb-4 inline-block text-sm font-semibold text-brand hover:underline">View or download receipt</Link>}

      <div className="grid gap-6 md:grid-cols-2">
        <div>
          <p className="text-xs text-ink-muted">Amount</p>
          <p className="font-display text-lg font-bold text-navy-800">
            {payment.amount != null ? `₱${payment.amount}` : 'To be confirmed'}
          </p>

          {payment.status === 'rejected' && payment.rejection_reason && (
            <p className="mt-2 text-sm text-red-600">Rejected: {payment.rejection_reason}</p>
          )}

          {payment.current_proof && (
            <div className="mt-3">
              <p className="text-xs text-ink-muted">Submitted proof</p>
              <button
                type="button"
                onClick={() => setShowProofPreview(true)}
                className="mt-1 block cursor-zoom-in rounded-lg border border-line"
              >
                <img
                  src={payment.current_proof.url}
                  alt={`Payment proof: ${payment.current_proof.original_name}`}
                  crossOrigin="use-credentials"
                  className="h-28 w-28 rounded-lg object-cover"
                />
              </button>
              <p className="mt-1 text-xs text-ink-muted">{payment.current_proof.original_name}</p>
              {payment.current_proof.reference_number && (
                <p className="text-xs text-ink-muted">Ref: {payment.current_proof.reference_number}</p>
              )}
            </div>
          )}

          {showProofPreview && payment.current_proof && (
            <div
              role="button"
              tabIndex={0}
              aria-label="Close preview"
              onClick={() => setShowProofPreview(false)}
              onKeyDown={(event) => event.key === 'Escape' && setShowProofPreview(false)}
              // Leaflet's own panes/controls sit at z-index up to 1000
              // (its zoom buttons are 1000) - a plain z-50 overlay would
              // render underneath the map on this same page.
              className="fixed inset-0 z-[1100] flex cursor-zoom-out items-center justify-center bg-black/80 p-6"
            >
              <img
                src={payment.current_proof.url}
                alt={`Payment proof: ${payment.current_proof.original_name}`}
                crossOrigin="use-credentials"
                className="max-h-full max-w-full rounded-lg object-contain"
              />
            </div>
          )}
        </div>

        <div>
          <p className="text-xs text-ink-muted">Payment method</p>
          <p className="mb-2 text-sm font-medium text-ink">{settlementMeta?.label ?? payment.settlement_method_label}</p>

          {isCash && (
            <p className="text-sm text-ink-muted">
              This booking is settled in cash, paid directly to the provider.
              {isProvider
                ? ' Confirm below once you have actually received it.'
                : ' Have the amount ready for the provider.'}
            </p>
          )}

          {!isCash && !payment.payment_method && (
            <p className="text-sm text-ink-muted">
              {isClient
                ? 'The provider’s payment details appear here once they accept this booking.'
                : 'Payment details appear once you accept this booking.'}
            </p>
          )}

          {!isCash && payment.payment_method && (
            <div className="space-y-2">
              <p className="text-xs text-ink-muted">Pay via {payment.payment_method.type_label}</p>
              {payment.payment_method.qr_image_url && (
                <img
                  src={payment.payment_method.qr_image_url}
                  alt="Payment QR code"
                  crossOrigin="use-credentials"
                  className="h-40 w-40 rounded-lg border border-line object-cover"
                />
              )}
              <p className="text-sm font-medium text-ink">{payment.payment_method.account_name}</p>
              {payment.payment_method.account_ref_masked && (
                <p className="text-xs text-ink-muted">{payment.payment_method.account_ref_masked}</p>
              )}
              {payment.payment_method.instructions && (
                <p className="text-xs text-ink-muted">{payment.payment_method.instructions}</p>
              )}
            </div>
          )}
        </div>
      </div>

      {isClient && !isCash && payment.payment_method && ['pending', 'rejected'].includes(payment.status) && (
        <form onSubmit={handleSubmitProof} className="mt-5 space-y-3 border-t border-line pt-4">
          <p className="text-sm font-medium text-ink">Submit your payment proof</p>
          <input
            type="file"
            accept="image/*"
            onChange={(event) => setProofFile(event.target.files?.[0] ?? null)}
            className="block w-full text-sm text-ink"
          />
          <input
            type="text"
            required
            value={referenceNumber}
            onChange={(event) => setReferenceNumber(event.target.value)}
            placeholder="Reference number"
            className="h-11 w-full rounded-lg border border-line bg-white px-3 text-sm text-ink focus:border-navy-500 focus:outline-none sm:max-w-xs"
          />
          <Input label="Amount paid (₱)" type="number" min="0.01" step="0.01" required
            value={declaredAmount} onChange={(event) => setDeclaredAmount(event.target.value)} />
          <Input label="Payment date (optional)" type="date" max={new Date().toISOString().slice(0, 10)}
            value={paidAt} onChange={(event) => setPaidAt(event.target.value)} />
          <Button type="submit" loading={submitProofMutation.isPending}>
            Submit payment proof
          </Button>
        </form>
      )}

      {(canConfirmReceipt || canReject) && (
        <div className="mt-5 space-y-3 border-t border-line pt-4">
          {!showVerifyConfirm && (
            <div className="flex flex-wrap gap-2">
              {canConfirmReceipt && (
                <Button onClick={() => setShowVerifyConfirm(true)}>
                  {isCash ? 'Confirm cash received' : 'Verify payment'}
                </Button>
              )}
              {canReject && !showRejectForm && (
                <Button variant="outline" onClick={() => setShowRejectForm(true)}>
                  Reject payment
                </Button>
              )}
            </div>
          )}

          {showVerifyConfirm && (
            <div className="space-y-2 rounded-lg bg-slate-50 p-3">
              <p className="text-sm font-medium text-ink">
                {isAdmin ? 'Have you confirmed with the provider that they received the' : 'Did you really receive the'} {isCash ? 'cash' : 'online'} payment
                {payment.amount != null ? ` of ₱${payment.amount}` : ''}?
              </p>
              <div className="flex flex-wrap gap-2">
                <Button
                  size="sm"
                  loading={verifyMutation.isPending}
                  onClick={() => verifyMutation.mutate()}
                >
                  {isAdmin ? 'Yes, receipt confirmed' : 'Yes, I received it'}
                </Button>
                <Button size="sm" variant="outline" onClick={() => setShowVerifyConfirm(false)}>
                  Not yet
                </Button>
              </div>
            </div>
          )}

          {showRejectForm && (
            <div className="space-y-2">
              {isAdmin ? <DecisionReasonFields options={PAYMENT_REASONS} category={rejectCategory} onCategory={setRejectCategory} reason={rejectReason} onReason={setRejectReason} maxLength={500} /> : (
              <textarea
                rows={2}
                value={rejectReason}
                onChange={(event) => setRejectReason(event.target.value)}
                placeholder="Reason for rejecting this payment"
                className="w-full rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink focus:border-navy-500 focus:outline-none"
              />
              )}
              <Button
                variant="danger"
                loading={rejectMutation.isPending}
                onClick={() => rejectMutation.mutate()}
                disabled={isAdmin ? (!rejectCategory || (rejectCategory === 'other' && !rejectReason.trim())) : !rejectReason.trim()}
              >
                Confirm rejection
              </Button>
            </div>
          )}
        </div>
      )}

    </Card>
  );
}

/**
 * Renders the booking report section component. It calls reportApi.submit, tracks requests that
 * change data. Receives booking, isClient.
 */
function BookingReportSection({ booking, isClient }) {
  const [open, setOpen] = useState(false);
  const [reason, setReason] = useState(isClient ? 'other' : 'non_payment');
  const [details, setDetails] = useState('');
  const [submitted, setSubmitted] = useState(false);
  const mutation = useMutation({
    /**
     * Runs the request or operation for this mutation. It calls reportApi.submit.
     */
    mutationFn: () => reportApi.submit({
      reportable_type: 'booking', reportable_id: booking.id, reason, details,
    }),
    /**
     * Updates the interface after the request succeeds.
     */
    onSuccess: () => { setSubmitted(true); setOpen(false); },
  });
  const reasons = Object.entries(REPORT_REASON_META).filter(([value]) => !isClient || value !== 'non_payment');

  return (
    <Card title="Report an issue">
      <p className="text-sm text-ink-muted">Reports about booking {booking.booking_code} are reviewed by an administrator. The other party receives only an appropriate status update.</p>
      {submitted ? <Alert tone="success" className="mt-3">Report submitted for administrator review.</Alert> : !open ? (
        <Button variant="outline" size="sm" className="mt-3" onClick={() => setOpen(true)}>
          {isClient ? 'Report this booking or provider' : 'Report this booking or client'}
        </Button>
      ) : (
        <form className="mt-4 space-y-3" onSubmit={(event) => { event.preventDefault(); mutation.mutate(); }}>
          {mutation.error && <Alert tone="error">{mutation.error.message ?? 'Failed to submit the report.'}</Alert>}
          <label className="block text-sm font-medium text-ink">Reason
            <select required aria-label="Report reason" value={reason} onChange={(event) => setReason(event.target.value)} className="mt-1 block h-11 w-full rounded-lg border border-line bg-white px-3 text-sm sm:max-w-xs">
              {reasons.map(([value, meta]) => <option key={value} value={value}>{meta.label}</option>)}
            </select>
          </label>
          <label className="block text-sm font-medium text-ink">Explanation
            <textarea required minLength={10} maxLength={2000} rows={3} value={details} onChange={(event) => setDetails(event.target.value)} placeholder="Explain what happened (at least 10 characters)" className="mt-1 block w-full rounded-lg border border-line bg-white px-3 py-2 text-sm" />
          </label>
          <div className="flex flex-wrap gap-2">
            <Button type="submit" loading={mutation.isPending} disabled={details.trim().length < 10}>Submit report</Button>
            <Button type="button" variant="outline" onClick={() => setOpen(false)}>Cancel</Button>
          </div>
        </form>
      )}
    </Card>
  );
}

/**
 * One review per completed booking (§17 / R-34..R-36): the client rates and
 * writes it. Only ever shown once
 * the booking is Completed - reviewing earlier is a 403 the backend already
 * enforces, so the client-side gate here is purely "don't show a form that
 * would just fail."
 */
function ReviewSection({ booking, isClient, isProvider }) {
  const queryClient = useQueryClient();
  const [rating, setRating] = useState(0);
  const [comment, setComment] = useState('');
  const [notice, setNotice] = useState(null);

  const { data: review, isPending } = useQuery({
    queryKey: queryKeys.reviews.forBooking(booking.id),
    /**
     * Loads the data associated with this query key. It calls reviewApi.forBooking.
     */
    queryFn: () => reviewApi.forBooking(booking.id),
  });

  /**
   * Handles invalidate for booking detail. It marks related queries for refresh.
   */
  const invalidate = () => queryClient.invalidateQueries({ queryKey: queryKeys.reviews.forBooking(booking.id) });

  const submitMutation = useMutation({
    /**
     * Runs the request or operation for this mutation. It calls reviewApi.submit.
     */
    mutationFn: () => reviewApi.submit(booking.id, { rating, comment: comment || undefined }),
    /**
     * Updates the interface after the request succeeds.
     */
    onSuccess: () => {
      invalidate();
      setNotice({ tone: 'success', message: 'Review submitted. Thank you!' });
    },
    /**
     * Handles a request failure so the caller or screen can report it. Receives error.
     */
    onError: (error) => setNotice({ tone: 'error', message: error?.message ?? 'Failed to submit your review.' }),
  });

  if (booking.status !== 'completed') {
    return null;
  }

  if (isPending) {
    return (
      <Card title="Review">
        <LoadingState label="Loading review…" />
      </Card>
    );
  }

  /**
   * Handles the submit. Receives event.
   */
  const handleSubmit = (event) => {
    event.preventDefault();
    setNotice(null);
    if (!rating) {
      setNotice({ tone: 'error', message: 'Please select a star rating.' });
      return;
    }
    submitMutation.mutate();
  };

  return (
    <Card title="Review">
      {notice && (
        <Alert tone={notice.tone} className="mb-4">
          {notice.message}
        </Alert>
      )}

      {!review && isClient && (
        <form onSubmit={handleSubmit} className="space-y-3">
          <div>
            <p className="mb-1.5 text-sm font-medium text-ink">Your rating</p>
            <StarRating value={rating} onChange={setRating} />
          </div>
          <textarea
            rows={3}
            value={comment}
            onChange={(event) => setComment(event.target.value)}
            placeholder="Tell other clients about your experience (optional)"
            className="w-full rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink focus:border-navy-500 focus:outline-none"
          />
          <Button type="submit" loading={submitMutation.isPending}>
            Submit review
          </Button>
        </form>
      )}

      {!review && isProvider && (
        <p className="text-sm text-ink-muted">The client hasn’t left a review for this booking yet.</p>
      )}

      {review && (
        <div className="space-y-3">
          <div className="flex items-center gap-2">
            <StarRating value={review.rating} size="sm" />
            {!review.is_visible && <Badge tone="neutral">Hidden</Badge>}
          </div>
          {review.comment && <p className="text-sm text-ink">{review.comment}</p>}

          {review.provider_reply && (
            <div className="rounded-lg bg-slate-50 p-3">
              <p className="text-xs font-medium text-ink-muted">Provider&apos;s reply</p>
              <p className="text-sm text-ink">{review.provider_reply}</p>
            </div>
          )}

        </div>
      )}
    </Card>
  );
}

/**
 * Shared between /client/bookings/:id and /provider/bookings/:id - the API
 * resource is the same `bookings/{id}` endpoint either way, scoped by
 * BookingPolicy, so one page renders the right actions per role rather than
 * duplicating the fetch/display logic per audience.
 */
export default function BookingDetailPage() {
  const { id } = useParams();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const { role } = useAuth();
  const [notice, setNotice] = useState(null);
  const [cancelReason, setCancelReason] = useState('');
  const [showCancelForm, setShowCancelForm] = useState(false);
  const [showEditForm, setShowEditForm] = useState(false);
  const [showDeleteConfirm, setShowDeleteConfirm] = useState(false);
  const [showAcceptConfirm, setShowAcceptConfirm] = useState(false);

  // Polled every 5s (same cadence as ConversationThreadPage) so the other
  // party's action - client sends payment proof, provider starts/completes
  // the job - shows up live instead of needing a manual page refresh.
  const { data: booking, isPending, isError, error, refetch } = useQuery({
    queryKey: queryKeys.bookings.detail(id),
    /**
     * Loads the data associated with this query key. It calls bookingApi.get.
     */
    queryFn: () => bookingApi.get(id),
    refetchInterval: POLL_FAST,
  });

  // Shares its cache with PaymentSection's own useQuery below (same key) -
  // only fetched once - so the "Mark completed" gate stays in sync with
  // whatever PaymentSection just did (submit proof / verify / reject).
  const { data: payment } = useQuery({
    queryKey: queryKeys.payments.forBooking(id),
    /**
     * Loads the data associated with this query key. It calls paymentApi.getForBooking.
     */
    queryFn: () => paymentApi.getForBooking(id),
    enabled: Boolean(booking),
    refetchInterval: POLL_FAST,
  });

  /**
   * Handles invalidate for booking detail. It marks related queries for refresh.
   */
  const invalidate = () => {
    queryClient.invalidateQueries({ queryKey: queryKeys.bookings.detail(id) });
    queryClient.invalidateQueries({ queryKey: ['bookings'] });
  };

  const backPath =
    role === ROLES.PROVIDER ? '/provider/bookings' : role === ROLES.ADMIN ? '/admin/bookings' : '/client/bookings';

  const deleteMutation = useMutation({
    /**
     * Runs the request or operation for this mutation. It calls bookingApi.remove.
     */
    mutationFn: () => bookingApi.remove(id),
    /**
     * Updates the interface after the request succeeds. It marks related queries for refresh,
     * uses React Router to change screens.
     */
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['bookings'] });
      queryClient.invalidateQueries({ queryKey: ['admin', 'bookings'] });
      navigate(backPath, { replace: true });
    },
  });

  const actionMutation = useMutation({
    /**
     * Runs the request or operation for this mutation. It calls bookingApi.accept and
     * bookingApi.reject. Receives action, payload.
     */
    mutationFn: ({ action, payload }) => {
      if (action === 'accept') return bookingApi.accept(id);
      if (action === 'reject') return bookingApi.reject(id, payload);
      if (action === 'cancel') return bookingApi.cancel(id, payload);
      return bookingApi.updateStatus(id, payload);
    },
    /**
     * Updates the interface after the request succeeds. Receives updated.
     */
    onSuccess: (updated) => {
      invalidate();
      setShowAcceptConfirm(false);
      setShowCancelForm(false);
      setCancelReason('');
      setNotice({ tone: 'success', message: `Booking is now ${updated.status_label}.` });
    },
    /**
     * Handles a request failure so the caller or screen can report it. Receives err.
     */
    onError: (err) => setNotice({ tone: 'error', message: err?.message ?? 'That action failed.' }),
  });

  const messageMutation = useMutation({
    /**
     * Runs the request or operation for this mutation. It calls conversationApi.start.
     */
    mutationFn: async () => {
      if (role === ROLES.CLIENT) {
        return conversationApi.start({ provider_profile_id: booking.provider.id });
      }

      // Provider may open or create the thread from their own booking.
      return conversationApi.start({ booking_id: booking.id });
    },
    /**
     * Updates the interface after the request succeeds. It uses React Router to change screens.
     * Receives conversation.
     */
    onSuccess: (conversation) => {
      navigate(`/${role}/messages/${conversation.id}`);
    },
    /**
     * Handles a request failure so the caller or screen can report it. Receives err.
     */
    onError: (err) => setNotice({ tone: 'error', message: err?.message ?? 'Could not open the conversation.' }),
  });

  if (isPending) {
    return <LoadingState label="Loading booking…" className="mt-10" />;
  }

  if (isError) {
    return <ErrorState description={error?.message} onRetry={() => refetch()} className="mt-10" />;
  }

  /**
   * Handles can transition to for booking detail. Receives target.
   */
  const canTransitionTo = (target) => (BOOKING_TRANSITIONS[booking.status] ?? []).includes(target);
  const isProvider = role === ROLES.PROVIDER;
  const isClient = role === ROLES.CLIENT;
  const isAdmin = role === ROLES.ADMIN;
  const price = booking.final_price ?? booking.quoted_price;
  // Mirrors BookingPolicy: a client may edit only while pending, and may
  // delete only once the booking no longer occupies the provider's calendar.
  const canEdit = isClient && booking.status === 'pending';
  const canDelete = isAdmin || (isClient && !['pending', 'accepted', 'in_progress'].includes(booking.status));

  return (
    <div className="mx-auto max-w-4xl space-y-5">
      {notice && <Alert tone={notice.tone}>{notice.message}</Alert>}

      <Card>
        {/* Summary bar: the two things worth seeing at a glance, code/service
            on the left, status/price on the right - everything else below is
            detail, not headline. */}
        <div className="flex flex-wrap items-start justify-between gap-4 border-b border-line px-5 py-4">
          <div>
            <p className="text-xs text-ink-muted">{booking.booking_code}</p>
            <p className="font-display text-lg font-semibold text-navy-800">{booking.service?.title}</p>
          </div>
          <div className="text-right">
            <StatusBadge status={booking.status} />
            <p className="mt-1 font-display text-xl font-bold text-navy-800">
              {price != null ? `₱${price}` : '—'}
            </p>
          </div>
        </div>

        <div className="grid gap-x-8 gap-y-5 px-5 py-5 md:grid-cols-2">
          {/* Left column: who, when, and any notes on the booking itself. */}
          <div className="space-y-5">
            <div className="grid grid-cols-2 gap-4">
              <div>
                <p className="text-xs text-ink-muted">{isProvider ? 'Client' : 'Provider'}</p>
                <p className="font-medium text-ink">
                  {isProvider ? booking.client?.full_name : booking.provider?.business_name}
                </p>
                {!isProvider && <VerifiedBadge verified={booking.provider?.is_verified} />}
              </div>
              <div>
                <p className="text-xs text-ink-muted">Date &amp; time</p>
                <p className="font-medium text-ink">
                  {booking.scheduled_date}
                  <br />
                  {booking.scheduled_start_time?.slice(0, 5)}–{booking.scheduled_end_time?.slice(0, 5)}
                </p>
              </div>
            </div>

            {booking.client_notes && (
              <div>
                <p className="text-xs text-ink-muted">Client notes</p>
                <p className="text-sm text-ink">{booking.client_notes}</p>
              </div>
            )}

            {booking.cancellation_reason && (
              <div>
                <p className="text-xs text-ink-muted">Cancellation reason</p>
                <p className="text-sm text-ink">{booking.cancellation_reason}</p>
              </div>
            )}
          </div>

          {/* Right column: where - kept together since the map only makes
              sense alongside the address that anchors it. */}
          <div>
            <p className="mb-2 text-xs text-ink-muted">Service location</p>
            {booking.location ? (
              <div className="space-y-2">
                <p className="text-sm text-ink">
                  {booking.location.address_line}
                  {booking.location.barangay?.name ? `, ${booking.location.barangay.name}` : ''}
                </p>
                {booking.location.landmark_notes && (
                  <p className="text-xs text-ink-muted">{booking.location.landmark_notes}</p>
                )}
                <LocationView latitude={booking.location.latitude} longitude={booking.location.longitude} height={200} />
                {isProvider && ['accepted', 'in_progress', 'completed'].includes(booking.status) && (
                  <a
                    href={`https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(`${booking.location.latitude},${booking.location.longitude}`)}`}
                    target="_blank"
                    rel="noreferrer"
                    className="inline-flex h-10 items-center justify-center rounded-lg bg-navy-700 px-4 text-sm font-semibold text-white hover:bg-navy-600"
                  >
                    Go to this location
                  </a>
                )}
              </div>
            ) : (
              <p className="text-sm text-ink-muted">
                {isProvider
                  ? 'The exact address appears here once you accept this booking.'
                  : 'Not available.'}
              </p>
            )}
          </div>
        </div>

        <div className="flex flex-wrap gap-2 border-t border-line px-5 py-4">
          {isProvider && canTransitionTo('accepted') && (
            <Button onClick={() => setShowAcceptConfirm(true)} disabled={actionMutation.isPending}>
              Accept
            </Button>
          )}
          {isProvider && canTransitionTo('rejected') && (
            <IconActionButton
              icon="close"
              label="Reject booking"
              onClick={() => actionMutation.mutate({ action: 'reject' })}
              loading={actionMutation.isPending}
            />
          )}
          {isProvider && canTransitionTo('in_progress') && (
            <Button
              onClick={() => actionMutation.mutate({ action: 'status', payload: 'in_progress' })}
              loading={actionMutation.isPending}
            >
              Start job
            </Button>
          )}
          {isProvider && canTransitionTo('completed') && payment?.status === 'verified' && (
            <Button
              onClick={() => actionMutation.mutate({ action: 'status', payload: 'completed' })}
              loading={actionMutation.isPending}
            >
              Mark completed
            </Button>
          )}
          {isProvider && canTransitionTo('completed') && payment && payment.status !== 'verified' && (
            <Button disabled title="Confirm you received the payment (see the Payment section below) before completing this job.">
              Mark completed
            </Button>
          )}
          {canEdit && (
            <Button variant="outline" onClick={() => setShowEditForm(true)}>
              Edit request
            </Button>
          )}
          {(isClient || isProvider) && canTransitionTo('cancelled') && !showCancelForm && (
            <Button variant="outline" onClick={() => setShowCancelForm(true)}>
              Cancel booking
            </Button>
          )}
          {canDelete && (
            <IconActionButton icon="trash" label="Delete booking" onClick={() => setShowDeleteConfirm(true)} />
          )}
          {(isClient || isProvider) && (
            <Button
              variant="outline"
              onClick={() => messageMutation.mutate()}
              loading={messageMutation.isPending}
            >
              Message {isClient ? 'provider' : 'client'}
            </Button>
          )}
          <Button variant="subtle" onClick={() => navigate(backPath)}>
            Back to bookings
          </Button>
        </div>

        {showCancelForm && (
          <div className="space-y-2 border-t border-line px-5 py-4">
            {booking.status === 'accepted' && (
              <p className="text-xs text-ink-muted">A reason is required once a booking has been accepted.</p>
            )}
            <textarea
              rows={2}
              value={cancelReason}
              onChange={(event) => setCancelReason(event.target.value)}
              placeholder="Reason for cancelling"
              className="w-full rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink focus:border-navy-500 focus:outline-none"
            />
            <Button
              variant="danger"
              loading={actionMutation.isPending}
              onClick={() => actionMutation.mutate({ action: 'cancel', payload: cancelReason || undefined })}
            >
              Confirm cancellation
            </Button>
          </div>
        )}
      </Card>

      <PaymentSection booking={booking} isClient={isClient} isProvider={isProvider} isAdmin={isAdmin} />
      {(isClient || isProvider) && <BookingReportSection booking={booking} isClient={isClient} />}
      <ReviewSection booking={booking} isClient={isClient} isProvider={isProvider} />

      {showEditForm && (
        <BookingEditor
          booking={booking}
          onClose={() => setShowEditForm(false)}
          onSaved={() => {
            setShowEditForm(false);
            invalidate();
            setNotice({ tone: 'success', message: 'Booking request updated.' });
          }}
        />
      )}

      <ConfirmDialog
        open={showAcceptConfirm}
        onClose={() => setShowAcceptConfirm(false)}
        onConfirm={() => actionMutation.mutate({ action: 'accept' })}
        title="Are you sure you want to accept this booking?"
        description={`${booking.client?.full_name ?? 'Client'} · ${booking.service?.title ?? 'Service'}`}
        confirmLabel="Accept Booking"
        loading={actionMutation.isPending}
        error={actionMutation.error?.message}
      >
        <p className="text-sm text-ink-muted">{booking.scheduled_date} at {booking.scheduled_start_time?.slice(0, 5)}. The service address becomes available after acceptance.</p>
      </ConfirmDialog>

      <ConfirmDialog
        open={showDeleteConfirm}
        onClose={() => {
          setShowDeleteConfirm(false);
          deleteMutation.reset();
        }}
        onConfirm={() => deleteMutation.mutate()}
        title="Delete this booking?"
        description={`${booking.booking_code} - ${booking.service?.title ?? ''}`}
        confirmLabel="Delete booking"
        tone="danger"
        loading={deleteMutation.isPending}
        error={deleteMutation.error?.message}
      >
        <p className="text-sm text-ink-muted">
          {isAdmin
            ? 'It is moved to the trash and hidden from both parties. Its payment and history stay on record, and it can be restored from All Bookings.'
            : 'It is removed from your booking history. Your payment record and any review you wrote stay on file with the platform.'}
        </p>
      </ConfirmDialog>
    </div>
  );
}

/**
 * A client editing their own pending request - the slot and the notes.
 * The backend re-runs the same lead-time / availability / conflict checks
 * as when the booking was first made, so a bad slot comes back as a
 * field error here instead of silently double-booking the provider.
 */
function BookingEditor({ booking, onClose, onSaved }) {
  const [date, setDate] = useState(booking.scheduled_date ?? '');
  const [start, setStart] = useState(booking.scheduled_start_time?.slice(0, 5) ?? '');
  const [notes, setNotes] = useState(booking.client_notes ?? '');

  const mutation = useMutation({
    /**
     * Runs the request or operation for this mutation. It calls bookingApi.update.
     */
    mutationFn: () => {
      const payload = { client_notes: notes || null };
      if (date !== booking.scheduled_date || start !== booking.scheduled_start_time?.slice(0, 5)) {
        payload.scheduled_date = date;
        payload.scheduled_start_time = start;
      }
      return bookingApi.update(booking.id, payload);
    },
    onSuccess: onSaved,
  });

  const err = mutation.error;

  return (
    <Modal
      open
      onClose={onClose}
      title="Edit booking request"
      description="You can change the schedule and your notes while the provider has not yet accepted."
      size="sm"
      footer={
        <>
          <Button variant="subtle" onClick={onClose} disabled={mutation.isPending}>
            Cancel
          </Button>
          <Button onClick={() => mutation.mutate()} loading={mutation.isPending}>
            Save changes
          </Button>
        </>
      }
    >
      <div className="grid gap-4">
        {err && !Object.keys(err.errors ?? {}).length && <Alert tone="error">{err.message}</Alert>}
        <div className="grid grid-cols-2 gap-3">
          <Input label="Date" type="date" required value={date} onChange={(e) => setDate(e.target.value)} error={fieldError(err, 'scheduled_date')} />
          <Input label="Start time" type="time" required value={start} onChange={(e) => setStart(e.target.value)} error={fieldError(err, 'scheduled_start_time')} />
        </div>
        <Textarea label="Notes for the provider" rows={3} value={notes} onChange={(e) => setNotes(e.target.value)} error={fieldError(err, 'client_notes')} />
      </div>
    </Modal>
  );
}
