import { isResume, ProviderDocumentManager, optionalDocumentLabel } from '@/components/verification/ProviderDocumentManager';
/** Implements the verification screen and connects its controls to the relevant data and actions. */

import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Alert } from '@/components/ui/Alert';
import { verificationApi } from '@/services/api/verificationApi';
import { Badge } from '@/components/ui/Badge';
import { VerifiedBadge } from '@/components/ui/VerifiedBadge';
import { LoadingState, ErrorState } from '@/components/ui/States';
import { useAuth } from '@/hooks/useAuth';
import { VerificationDocumentPreview } from '@/components/verification/VerificationDocumentPreview';
import { providerApi } from '@/services/api/providerApi';
import { publicApi } from '@/services/api/publicApi';

const DOCUMENTS = [
  { key: 'government_id_front', value: 'government_id', subtype: 'front', label: 'Government-issued ID (Front)', required: true, imageOnly: true },
  { key: 'government_id_back', value: 'government_id', subtype: 'back', label: 'Government-issued ID (Back)', required: true, imageOnly: true },
  { key: 'selfie_with_id', value: 'selfie_with_id', label: 'Selfie with ID', required: true, capture: 'user', imageOnly: true },
  { key: 'barangay_clearance', value: 'barangay_clearance', label: 'Proof of Address (Barangay Certificate/Clearance)', required: true, imageOnly: true },
];
const MAX_IMAGE_SIZE_BYTES = 4 * 1024 * 1024;
const MAX_DOCUMENT_SIZE_BYTES = 25 * 1024 * 1024;

/**
 * Renders the provider verification screen. It calls verificationApi.myStatus and
 * verificationApi.uploadDocument, reads cached query results and their loading or error state,
 * marks related queries for refresh.
 */
export default function ProviderVerificationPage() {
  const queryClient = useQueryClient();
  const { refreshUser } = useAuth();
  const statusQuery = useQuery({ queryKey: ['provider', 'verification'], queryFn: verificationApi.myStatus });
  const [uploadingType, setUploadingType] = useState(null);
  const [files, setFiles] = useState({});
  const [idClassification, setIdClassification] = useState('driver_license');
  const [profileEdits, setProfileEdits] = useState({});
  const [profileSaving, setProfileSaving] = useState(false);
  const [notice, setNotice] = useState(null);
  const [previewDocument, setPreviewDocument] = useState(null);
  const documents = Array.isArray(statusQuery.data?.documents) ? statusQuery.data.documents : [];
  const identityDocuments = documents.filter((doc) => doc.document_type !== 'skill_certificate' && !isResume(doc));
  const latestDocuments = DOCUMENTS.reduce((result, document) => {
    result[document.key] = documents.find((item) => item.document_type === document.value && item.document_subtype === (document.subtype ?? null));
    return result;
  }, {});

  /**
   * Handles the file change. Receives event, document.
   */
  const handleFileChange = (event, document) => {
    const file = event.target.files?.[0] ?? null;
    const maxBytes = document.imageOnly ? MAX_IMAGE_SIZE_BYTES : MAX_DOCUMENT_SIZE_BYTES;
    const maxLabel = document.imageOnly ? '4 MB' : '25 MB';

    if (file && file.size > maxBytes) {
      event.target.value = '';
      setFiles((current) => ({ ...current, [document.key]: null }));
      setNotice({ tone: 'error', message: `${file.name} exceeds the ${maxLabel} limit. Choose a smaller file.` });
      return;
    }

    setNotice(null);
    setFiles((current) => ({ ...current, [document.key]: file }));
  };

  /**
   * Handles the submit. It calls verificationApi.uploadDocument, marks related queries for
   * refresh, collects form or upload fields. Receives e, documentType.
   */
  const handleSubmit = async (e, documentType) => {
    e.preventDefault();
    const file = files[documentType];
    if (!file) return;

    const existing = latestDocuments[documentType];
    if (existing && ['pending', 'rejected'].includes(existing.status)
      && !window.confirm('A file is already submitted. Do you want to submit a new file?')) {
      return;
    }

    setNotice(null);
    setUploadingType(documentType);

    const formData = new FormData();
    formData.append('document', file);
    const definition = DOCUMENTS.find((item) => item.key === documentType);
    formData.append('document_type', definition.value);
    if (definition.subtype) formData.append('document_subtype', definition.subtype);
    if (definition.value === 'government_id') formData.append('id_classification', idClassification);

    try {
      await verificationApi.uploadDocument(formData);
      await queryClient.invalidateQueries({ queryKey: ['provider', 'verification'] });
      await statusQuery.refetch();
      await refreshUser();
      setNotice({ tone: 'success', message: 'Document submitted for administrator review.' });
      setFiles((current) => ({ ...current, [documentType]: null }));
    } catch (error) {
      setNotice({
        tone: 'error',
        message: Object.values(error?.errors ?? {}).flat()[0] ?? error?.message ?? 'Failed to upload document.',
      });
    } finally {
      setUploadingType(null);
    }
  };

  /**
   * Saves the profile. It calls providerApi.updateMyProfile. Receives event.
   */
  const saveProfile = async (event) => {
    event.preventDefault();
    setProfileSaving(true);
    try {
      await providerApi.updateMyProfile({ service_category_id: profile.service_category_id || null, experience_years: profile.experience_years || 0 });
      setNotice({ tone: 'success', message: 'Provider details saved.' });
    } catch (error) {
      setNotice({ tone: 'error', message: Object.values(error?.errors ?? {}).flat()[0] ?? error?.message ?? 'Failed to save provider details.' });
    } finally {
      setProfileSaving(false);
    }
  };

  const profileQuery = useQuery({ queryKey: ['provider', 'profile'], queryFn: providerApi.getMyProfile });
  const categoriesQuery = useQuery({ queryKey: ['service-categories', 'active'], queryFn: publicApi.listCategories });
  const categories = categoriesQuery.data ?? [];
  const profile = profileQuery.data ? { ...profileQuery.data, ...profileEdits } : null;

  return (
    <Card title="Provider verification" className="mx-auto max-w-2xl">
      <p className="mb-4 text-sm text-ink-muted">
        Account verification requires both sides of your government ID, a selfie with your ID, and barangay proof of address. Once your account is verified, you can use services, bookings, and messaging regardless of your professional certificate or BioData / Resume status.
      </p>
      <p className="mb-4 text-xs text-ink-muted">
        SERBISYOLINK verification means documents were reviewed by an administrator. It does not establish government validation, background clearance, or a guarantee of safety.
      </p>
      {statusQuery.data?.verification_status === 'approved' && (
        <Alert tone="warning" className="mb-4">
        Replacing a required identity document will pause your verified status and provider business access until all current required documents receive final approval again.
        </Alert>
      )}
      {statusQuery.isPending && <LoadingState label="Loading verification status…" />}
      {statusQuery.isError && <ErrorState description={statusQuery.error?.message} onRetry={() => statusQuery.refetch()} />}
      {statusQuery.data && (
        <div className="mb-5 rounded-lg bg-navy-50 p-4">
          <div className="flex items-center gap-2 text-sm font-medium text-ink">
            Account verification:
            {statusQuery.data.verification_status === 'approved' ? <VerifiedBadge verified />
              : <Badge tone={statusQuery.data.verification_status === 'rejected' ? 'danger' : 'warning'}>
                {statusQuery.data.verification_status === 'rejected' ? 'Rejected' : 'Pending'}
              </Badge>}
          </div>
          {statusQuery.data.rejection_reason && <p className="mt-2 text-sm text-ink-muted">Reason: {statusQuery.data.rejection_reason}</p>}
          <ul className="mt-3 space-y-1 text-sm text-ink-muted">
            {DOCUMENTS.filter((document) => document.required).map((document) => {
              const current = latestDocuments[document.key];
              return <li key={document.key}>{document.label}: {current?.status === 'approved' ? 'Approved' : current?.status === 'rejected' ? 'Rejected — replace this document' : 'Required or under review'}</li>;
            })}
          </ul>
          {identityDocuments.length > 0 && (
            <div className="mt-4 border-t border-line pt-3">
              <p className="mb-2 text-sm font-medium">Submitted documents</p>
              {identityDocuments.map((doc) => (
                <div key={doc.id} className="flex flex-wrap items-center justify-between gap-2 py-1 text-sm">
                  <span>{doc.original_name} ({optionalDocumentLabel(doc)})</span>
                  <span>{doc.status} · <button type="button" onClick={() => setPreviewDocument(doc)} aria-label={`View ${doc.original_name}`} className="text-brand underline">View</button></span>
                </div>
              ))}
            </div>
          )}
        </div>
      )}
      {notice && (
        <Alert tone={notice.tone} className="mb-4">
          {notice.message}
        </Alert>
      )}

      {profile && (
        <form onSubmit={saveProfile} className="mb-4 rounded-lg border border-line p-4">
          <p className="mb-3 text-sm font-semibold text-ink">Provider details</p>
          <label className="mb-1 block text-sm font-semibold text-ink" htmlFor="service-category">Service category</label>
          <select id="service-category" required value={profile.service_category_id ?? ''} onChange={(event) => setProfileEdits({ ...profileEdits, service_category_id: event.target.value })} className="block w-full rounded-lg border border-line bg-white px-3 py-2 text-sm">
            <option value="">Select an active category</option>
            {categories.map((category) => <option key={category.id} value={category.id}>{category.name}</option>)}
          </select>
          <label className="mb-1 mt-3 block text-sm font-semibold text-ink" htmlFor="experience-years">Years of experience</label>
          <input id="experience-years" required type="number" min="0" max="60" value={profile.experience_years ?? ''} onChange={(event) => setProfileEdits({ ...profileEdits, experience_years: event.target.value })} className="block w-full rounded-lg border border-line px-3 py-2 text-sm" />
          <Button type="submit" className="mt-3" loading={profileSaving}>Save provider details</Button>
        </form>
      )}
      <div className="space-y-4">
        <div className="rounded-lg border border-line p-4">
          <p className="mb-2 text-sm font-semibold text-ink">Government-issued ID</p>
          <select aria-label="ID classification" value={idClassification} onChange={(event) => setIdClassification(event.target.value)} className="mb-3 block w-full rounded-lg border border-line bg-white px-3 py-2 text-sm">
            <option value="driver_license">Driver&apos;s License</option><option value="umid">UMID</option><option value="philid">PhilID</option><option value="tin">TIN</option><option value="passport">Passport</option>
          </select>
          <p className="mb-3 text-xs text-ink-muted">Upload both sides as JPG, PNG, or WebP images. Maximum 4 MB per file.</p>
          {DOCUMENTS.filter((document) => document.value === 'government_id').map((document) => latestDocuments[document.key]?.status === 'approved' && !latestDocuments[document.key]?.replacement_requested ? (
            <div key={document.key} className="mb-3 rounded-lg bg-navy-50 p-3 text-sm text-ink-muted">{document.label}: Approved. Replacement requires an administrator request.</div>
          ) : (
            <form key={document.key} onSubmit={(event) => handleSubmit(event, document.key)} className="mb-3 rounded-lg border border-line p-3 last:mb-0">
              <label htmlFor={`${document.key}-file`} className="mb-1 block text-sm font-semibold text-ink">{document.label}</label>
              <input id={`${document.key}-file`} type="file" accept="image/jpeg,image/png,image/webp" onChange={(event) => handleFileChange(event, document)} className="block w-full text-sm text-ink-muted file:mr-4 file:rounded-lg file:border-0 file:bg-navy-50 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-navy-700" />
              <Button type="submit" className="mt-3" loading={uploadingType === document.key} disabled={!files[document.key] || Boolean(uploadingType)}>Upload {document.label}</Button>
            </form>
          ))}
        </div>
        {DOCUMENTS.filter((document) => document.value !== 'government_id').map((document) => (
          latestDocuments[document.key]?.status === 'approved' && !latestDocuments[document.key]?.replacement_requested ? (
            <div key={document.value} className="rounded-lg border border-line bg-navy-50 p-4">
              <p className="text-sm font-semibold text-ink">{document.label}</p>
              <p className="mt-1 text-sm text-ink-muted">Approved. Uploading a replacement is disabled unless an administrator requests a new copy.</p>
            </div>
          ) : (
          <form key={document.key} onSubmit={(event) => handleSubmit(event, document.key)} className="rounded-lg border border-line p-4">
            <label htmlFor={`${document.key}-file`} className="mb-1 block text-sm font-semibold text-ink">
              {document.label}
            </label>
            {latestDocuments[document.key]?.status === 'pending' && <p className="mb-2 text-sm text-amber-700">Submitted for administrator review. Choose a new file and upload to request resubmission.</p>}
            <p className="mb-2 text-xs text-ink-muted">{document.imageOnly ? 'JPG, PNG, or WebP only. Maximum 4 MB.' : 'JPEG, PNG, WebP, or PDF. Maximum 25 MB.'}</p>
            <input
              id={`${document.key}-file`}
              type="file"
              accept={document.imageOnly ? 'image/jpeg,image/png,image/webp' : 'image/jpeg,image/png,image/webp,application/pdf'}
              capture={document.capture}
              multiple={document.multiple}
              onChange={(event) => handleFileChange(event, document)}
              className="block w-full text-sm text-ink-muted file:mr-4 file:rounded-lg file:border-0 file:bg-navy-50 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-navy-700 hover:file:bg-navy-100"
            />
            <Button type="submit" className="mt-3" loading={uploadingType === document.key} disabled={!files[document.key] || Boolean(uploadingType)}>
              Upload {document.label}
            </Button>
          </form>
          )
        ))}
      </div>
      {statusQuery.isSuccess && <ProviderDocumentManager documents={documents} onChange={() => statusQuery.refetch()} onView={setPreviewDocument} />}
      {previewDocument && <VerificationDocumentPreview document={previewDocument} onClose={() => setPreviewDocument(null)} />}
    </Card>
  );
}
