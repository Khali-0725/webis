import { documentStatusLabel, isResume, optionalDocumentLabel } from '@/components/verification/ProviderDocumentManager';
/** Implements the verification screen and connects its controls to the relevant data and actions. */

import { DecisionReasonFields, VERIFICATION_REASONS } from '@/components/ui/DecisionReasonFields';
import { useState } from 'react';
import { Link } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { IconActionButton } from '@/components/ui/IconActionButton';
import { Alert } from '@/components/ui/Alert';
import { Badge } from '@/components/ui/Badge';
import { VerifiedBadge } from '@/components/ui/VerifiedBadge';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Pagination } from '@/components/ui/Pagination';
import { LoadingState, EmptyState, ErrorState } from '@/components/ui/States';
import { VerificationDocumentPreview } from '@/components/verification/VerificationDocumentPreview';
import { verificationApi } from '@/services/api/verificationApi';

const TABS = [
  { key: 'unverified', label: 'Unverified', params: { status: 'pending', ready: false } },
  { key: 'pending_activation', label: 'Pending Activation', params: { status: 'pending', ready: true } },
  { key: 'verified', label: 'Verified', params: { status: 'approved' } },
  { key: 'rejected', label: 'Rejected', params: { status: 'rejected' } },
];

/**
 * Renders the admin verification screen. It calls verificationApi.listProviders and
 * verificationApi.listDocuments, reads cached query results and their loading or error state,
 * marks related queries for refresh.
 */
export default function AdminVerificationPage() {
  const queryClient = useQueryClient();
  const [tab, setTab] = useState('unverified');
  const [page, setPage] = useState(1);
  const [action, setAction] = useState(null);
  const [reason, setReason] = useState('');
  const [reasonCategory, setReasonCategory] = useState('');
  const rejection = { reason_category: reasonCategory, ...(reasonCategory === 'other' ? { reason: reason.trim() } : {}) };
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState(null);
  const [actionError, setActionError] = useState(null);
  const [previewDocument, setPreviewDocument] = useState(null);
  const [optionalPage, setOptionalPage] = useState(1);
  const params = { ...TABS.find((item) => item.key === tab).params, page };

  const { data, isPending, isError, error, refetch } = useQuery({
    queryKey: ['admin', 'verification', tab, params],
    /**
     * Loads the data associated with this query key. It calls verificationApi.listProviders.
     */
    queryFn: () => verificationApi.listProviders(params),
  });
  const { data: pendingDocumentsData } = useQuery({
    queryKey: ['admin', 'verification', 'pending-documents', optionalPage],
    /**
     * Loads the data associated with this query key. It calls verificationApi.listDocuments.
     */
    queryFn: () => verificationApi.listDocuments({ status: 'pending', optional_only: 1, per_page: 20, page: optionalPage }),
  });
  const { data: countData } = useQuery({
    queryKey: ['admin', 'verification', 'counts'],
    /**
     * Loads the data associated with this query key. It calls verificationApi.listDocuments.
     */
    queryFn: () => verificationApi.listDocuments({ status: 'pending', per_page: 1 }),
  });
  const profiles = data?.items ?? [];
  const pendingOptionalDocuments = (pendingDocumentsData?.items ?? []).filter((document) => ['skill_certificate', 'other'].includes(document.document_type));

  /**
   * Handles change tab for verification. Receives next.
   */
  const changeTab = (next) => {
    setTab(next);
    setPage(1);
  };

  /**
   * Handles run action for verification. It calls verificationApi.bulk and
   * verificationApi.approveProvider, marks related queries for refresh.
   */
  const runAction = async () => {
    if (!action) return;
    setBusy(true);
    setActionError(null);
    try {
      if (action.kind === 'bulk') {
        const result = await verificationApi.bulk(action.ids, action.decision, action.decision === 'reject' ? rejection : undefined);
        setNotice({ tone: 'success', message: `${result.processed} document(s) reviewed; ${result.skipped} ineligible document(s) skipped. Final provider approval remains separate.` });
      } else if (action.kind === 'provider') {
        await verificationApi.approveProvider(action.providerId);
        setNotice({ tone: 'success', message: 'Provider verified after required document checks.' });
      } else if (action.kind === 'replacement') {
        await verificationApi.requestReplacement(action.id);
        setNotice({ tone: 'success', message: 'Replacement requested from provider.' });
      } else if (action.decision === 'approve') {
        await verificationApi.approveDocument(action.id);
        setNotice({ tone: 'success', message: 'Document approved. Account verification is reviewed separately.' });
      } else {
        await verificationApi.rejectDocument(action.id, rejection);
        setNotice({ tone: 'success', message: 'Document rejected with the recorded reason.' });
      }
      setAction(null);
      setOptionalPage(1);
      setReason(''); setReasonCategory('');
      await queryClient.invalidateQueries({ queryKey: ['admin', 'verification'] });
    } catch (err) {
      setActionError(err?.message ?? 'Could not finish the review.');
    } finally {
      setBusy(false);
    }
  };

  return (
    <Card title="Provider verification">
      <p className="mb-4 text-sm text-ink-muted">
        Verification means an administrator reviewed submitted documents. It does not mean government validation,
        a criminal background check, or a guarantee of safety.
      </p>
      <p className="mb-4 text-sm text-ink-muted">
        Providers start in Unverified. After both ID sides, selfie, and proof of address are approved, they move to Pending Activation for final approval.
      </p>
      {notice && <Alert tone={notice.tone} className="mb-4">{notice.message}</Alert>}

      <div className="mb-4 flex flex-wrap gap-2" role="tablist" aria-label="Verification status">
        {TABS.map((item) => (
          <button key={item.key} type="button" role="tab" aria-selected={tab === item.key}
            className={`rounded-lg px-3 py-2 text-sm font-medium ${tab === item.key ? 'bg-navy-700 text-white' : 'bg-navy-50 text-navy-700'}`}
            onClick={() => changeTab(item.key)}>
            {item.label} {countData?.meta?.counts?.[item.key] ?? ''}
          </button>
        ))}
      </div>

      {pendingOptionalDocuments.length > 0 && (
        <div className="mb-5 rounded-lg border border-amber-200 bg-amber-50 p-4">
          <p className="font-semibold text-ink">Pending optional documents</p>
          <p className="mt-1 text-sm text-ink-muted">Professional certificates and résumés are reviewed separately from provider account approval.</p>
          <ul className="mt-3 space-y-2 text-sm">
            {pendingOptionalDocuments.map((document) => (
              <li key={document.id} className="flex flex-wrap items-center justify-between gap-2 border-t border-amber-200 pt-2">
                <span>{document.provider?.user_full_name} · {optionalDocumentLabel(document)} · {document.original_name}</span>
                <span className="flex gap-2">
                  <IconActionButton icon="eye" label={`View ${document.original_name}`} onClick={() => setPreviewDocument(document)} />
                  <IconActionButton icon="check" label={`Approve ${document.original_name}`} onClick={() => setAction({ kind: 'document', decision: 'approve', id: document.id })} />
                  <IconActionButton icon="decline" label={`Decline ${document.original_name}`} onClick={() => setAction({ kind: 'document', decision: 'reject', id: document.id })} />
                </span>
              </li>
            ))}
          </ul>
          <Pagination meta={pendingDocumentsData?.meta} onChange={setOptionalPage} />
        </div>
      )}

      {isPending && <LoadingState label="Loading providers…" />}
      {isError && <ErrorState description={error?.message} onRetry={() => refetch()} />}
      {!isPending && !isError && profiles.length === 0 && (
        <EmptyState title="No providers in this view"
          description="Providers will appear here when they match this verification stage." />
      )}
      {!isPending && !isError && profiles.length > 0 && (
        <div className="space-y-4">
          {profiles.map((profile) => (
            <div key={profile.id} className="rounded-lg border border-line p-4">
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                  <Link to={`/admin/providers/${profile.id}`} className="font-semibold text-navy-700 hover:underline">{profile.owner_name}</Link>
                  <p className="text-sm text-ink-muted">{profile.business_name || 'Business name not set'}</p>
                </div>
                {profile.verification_status === 'approved'
                  ? <VerifiedBadge verified />
                  : <Badge tone={profile.verification_status === 'rejected' ? 'danger' : 'warning'}>{profile.verification_status}</Badge>}
              </div>
              <div className="mt-3 flex flex-wrap gap-2 text-sm">
                <span>ID front: {profile.required_documents.government_id_front}</span>
                <span>ID back: {profile.required_documents.government_id_back}</span>
                <span>Selfie with ID: {profile.required_documents.selfie_with_id}</span>
                <span>Proof of address: {profile.required_documents.barangay_clearance}</span>
              </div>
              <div className="mt-2 space-y-1 text-sm text-ink-muted">
                {!profile.documents.some((doc) => doc.document_type === 'skill_certificate') && <p>Professional certificates: Not Submitted</p>}
                {!profile.documents.some(isResume) && <p>BioData / Resume: Not Submitted</p>}
              </div>
              {profile.rejection_reason && <p className="mt-2 text-sm text-ink-muted">Reason: {profile.rejection_reason}</p>}
              {profile.documents.length === 0 ? (
                <p className="mt-3 text-sm text-ink-muted">No documents submitted yet.</p>
              ) : (
                <ul className="mt-3 space-y-2 border-t border-line pt-3 text-sm">
                  {profile.documents.map((doc) => (
                    <li key={doc.id} className="flex flex-wrap items-center justify-between gap-2">
                      <span>{optionalDocumentLabel(doc)}{doc.document_type === 'government_id' && doc.document_subtype ? ` (${doc.document_subtype})` : ''}{doc.id_classification ? ` · ${doc.id_classification.replaceAll('_', ' ')}` : ''} · {doc.original_name} · {documentStatusLabel(doc)}{doc.review_notes && <span className="block text-xs text-ink-muted">Review comment: {doc.review_notes}</span>}</span>
                      <span className="flex flex-wrap gap-2">
                        <IconActionButton icon="eye" label={`View ${doc.original_name}`} onClick={() => setPreviewDocument(doc)} />
                        {doc.status === 'pending' && <>
                          <IconActionButton icon="check" label={`Approve ${doc.original_name}`} onClick={() => setAction({ kind: 'document', decision: 'approve', id: doc.id })} />
                          <IconActionButton icon="decline" label={`Decline ${doc.original_name}`} onClick={() => setAction({ kind: 'document', decision: 'reject', id: doc.id })} />
                        </>}
                        {doc.status === 'approved' && !doc.replacement_requested && (
                          <IconActionButton icon="settings" label={`Request a new ${doc.document_type.replaceAll('_', ' ')} from ${profile.owner_name}`} onClick={() => setAction({ kind: 'replacement', id: doc.id })} />
                        )}
                      </span>
                    </li>
                  ))}
                </ul>
              )}
              {profile.verification_status !== 'approved' && profile.required_documents.government_id_front === 'approved' && profile.required_documents.government_id_back === 'approved' && profile.required_documents.selfie_with_id === 'approved' && profile.required_documents.barangay_clearance === 'approved' && (
                <Button className="mt-3" size="sm" onClick={() => setAction({ kind: 'provider', providerId: profile.id })}>Verify provider</Button>
              )}
              {profile.verification_status !== 'approved' && (profile.required_documents.government_id_front !== 'approved' || profile.required_documents.government_id_back !== 'approved' || profile.required_documents.selfie_with_id !== 'approved' || profile.required_documents.barangay_clearance !== 'approved') && (
                <p className="mt-3 text-sm text-ink-muted">The provider must submit and receive approval for both ID sides, selfie with ID, and proof of address before final verification.</p>
              )}
            </div>
          ))}
        </div>
      )}
      <Pagination meta={data?.meta} onChange={setPage} />

      {previewDocument && <VerificationDocumentPreview document={previewDocument} onClose={() => setPreviewDocument(null)} />}

      <ConfirmDialog open={Boolean(action)} onClose={() => { setAction(null); setActionError(null); setReason(''); setReasonCategory(''); }}
        onConfirm={runAction} title={action?.kind === 'provider' ? 'Verify this provider?' : action?.kind === 'replacement' ? 'Request a replacement?' : `${action?.decision === 'reject' ? 'Decline' : 'Approve'} selected document${action?.kind === 'bulk' ? 's' : ''}?`}
        description={action?.kind === 'provider' ? 'Both ID sides, selfie with ID, and proof of address must already be approved.' : action?.kind === 'replacement' ? 'The provider will be allowed to upload a new copy of this approved document.' : 'This decision is recorded in the audit log.'}
        confirmLabel={action?.kind === 'provider' ? 'Verify provider' : action?.kind === 'replacement' ? 'Request replacement' : action?.decision === 'reject' ? 'Decline' : 'Approve'}
        disabled={action?.decision === 'reject' && (!reasonCategory || (reasonCategory === 'other' && reason.trim().length < 5))}
        tone={action?.decision === 'reject' ? 'danger' : 'primary'} loading={busy} error={actionError}>
        {action?.decision === 'reject' && <DecisionReasonFields options={VERIFICATION_REASONS} category={reasonCategory} onCategory={setReasonCategory} reason={reason} onReason={setReason} maxLength={500} />}
      </ConfirmDialog>
    </Card>
  );
}
