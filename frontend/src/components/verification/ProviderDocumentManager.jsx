import { useState } from 'react';
import { Alert } from '@/components/ui/Alert';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { Input } from '@/components/ui/Input';
import { Select } from '@/components/ui/Select';
import { verificationApi } from '@/services/api/verificationApi';

const certificateTypes = [
  { value: 'tesda', label: 'TESDA Certificate' },
  { value: 'prc', label: 'PRC License or Certificate' },
  { value: 'training', label: 'Training Certificate' },
  { value: 'other_certificate', label: 'Other Professional Certificate' },
];

const providerDocumentAccept = '.pdf,.jpg,.jpeg,.png';

const documentStatuses = { pending: 'Pending Review', approved: 'Verified', rejected: 'Rejected' };

export function isResume(document) {
  return document.document_type === 'other' && document.document_subtype === 'resume';
}

export function documentStatusLabel(document) {
  return isResume(document) ? 'Submitted' : documentStatuses[document.status] ?? document.status;
}

export function optionalDocumentLabel(document) {
  if (isResume(document)) return 'BioData / Resume';
  if (document.document_type === 'skill_certificate') {
    return certificateTypes.find((choice) => choice.value === document.document_subtype)?.label ?? 'Professional Certificate';
  }
  if (document.document_subtype === 'portfolio') return 'Legacy attachment';
  return document.document_type.replaceAll('_', ' ');
}

export function ProviderDocumentManager({ documents, onChange, onView }) {
  const [draft, setDraft] = useState(null);
  const [pendingDelete, setPendingDelete] = useState(null);
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState(null);
  const certificates = documents.filter((document) => document.document_type === 'skill_certificate');
  const resume = documents.find(isResume);

  function open(kind, document) {
    setNotice(null);
    setDraft({ kind, document, type: document?.document_subtype || 'other_certificate' });
  }

  async function upload(event) {
    event.preventDefault();
    const file = event.currentTarget.elements.document.files[0];
    if (!file) return;
    setNotice(null);
    if (file.size > 25 * 1024 * 1024) {
      setNotice({ tone: 'error', message: 'Select a file of 25 MB or less.' });
      return;
    }

    const form = new FormData();
    form.append('document', file);
    form.append('document_type', draft.kind === 'resume' ? 'other' : 'skill_certificate');
    form.append('document_subtype', draft.kind === 'resume' ? 'resume' : draft.type);
    if (draft.document) form.append('replace_id', draft.document.id);
    setBusy(true);
    try {
      await verificationApi.uploadDocument(form);
      setDraft(null);
      await onChange();
      setNotice({ tone: 'success', message: draft.kind === 'resume' ? 'BioData / Resume submitted.' : 'Certificate submitted for review.' });
    } catch (error) {
      setNotice({ tone: 'error', message: Object.values(error?.errors ?? {}).flat()[0] ?? error.message });
    } finally {
      setBusy(false);
    }
  }

  async function remove() {
    setBusy(true);
    setNotice(null);
    try {
      await verificationApi.deleteDocument(pendingDelete.id);
      setPendingDelete(null);
      await onChange();
      setNotice({ tone: 'success', message: 'Document removed.' });
    } catch (error) {
      setNotice({ tone: 'error', message: error.message ?? 'Could not delete the document.' });
    } finally {
      setBusy(false);
    }
  }

  function item(document, kind) {
    return (
      <li key={document.id} className="flex flex-wrap items-start justify-between gap-2 border-t border-line py-3">
        <div className="min-w-0 break-words text-sm">
          <p className="font-medium text-ink">{optionalDocumentLabel(document)}</p>
          <p>{document.original_name}</p>
          {document.created_at && <p className="text-xs text-ink-muted">Submitted {new Date(document.created_at).toLocaleDateString('en-PH', { timeZone: 'Asia/Manila' })}</p>}
          <Badge tone={kind === 'resume' || document.status === 'approved' ? 'success' : document.status === 'rejected' ? 'danger' : 'warning'}>
            {documentStatusLabel(document)}
          </Badge>
          {document.review_notes && <p className="mt-1 text-xs text-ink-muted">Review comment: {document.review_notes}</p>}
        </div>
        <div className="flex flex-wrap gap-1">
          <Button size="sm" variant="subtle" aria-label={'View ' + document.original_name} onClick={() => onView(document)}>View</Button>
          <Button size="sm" variant="subtle" aria-label={'Replace ' + document.original_name} disabled={busy} onClick={() => open(kind, document)}>Replace</Button>
          <Button size="sm" variant="outline" aria-label={'Delete ' + document.original_name} disabled={busy} onClick={() => setPendingDelete(document)}>Delete</Button>
        </div>
      </li>
    );
  }

  return (
    <div id="optional-documents" className="mt-5 space-y-4">
      {notice && <Alert tone={notice.tone}>{notice.message}</Alert>}
      <section className="rounded-lg border border-line p-4">
        <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
          <h2 className="font-semibold text-ink">Professional certificates (optional)</h2>
          <Button size="sm" variant="outline" disabled={busy} onClick={() => open('certificate')}>Upload certificate</Button>
        </div>
        {certificates.length ? <ul>{certificates.map((document) => item(document, 'certificate'))}</ul>
          : <p className="text-sm text-ink-muted">Not Submitted. No professional certificates have been uploaded.</p>}
      </section>
      <section className="rounded-lg border border-line p-4">
        <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
          <h2 className="font-semibold text-ink">BioData / Resume (optional)</h2>
          {!resume && <Button size="sm" variant="outline" disabled={busy} onClick={() => open('resume')}>Upload BioData / Resume</Button>}
        </div>
        {resume ? <ul>{item(resume, 'resume')}</ul> : <p className="text-sm text-ink-muted">Not Submitted. No BioData / Resume uploaded.</p>}
      </section>
      {draft && (
        <form key={draft.kind + (draft.document?.id ?? '')} className="space-y-3 rounded-lg border border-line p-4" onSubmit={upload}>
          <p className="text-sm font-semibold">{draft.document ? 'Replace document' : 'Upload document'}</p>
          {draft.kind === 'certificate' && <Select label="Certificate type" options={certificateTypes} value={draft.type}
            disabled={busy} onChange={(event) => setDraft({ ...draft, type: event.target.value })} />}
          <Input label="Document file" name="document" type="file" accept={providerDocumentAccept} required disabled={busy}
            hint="PDF, JPG, or PNG. Maximum 25 MB." />
          <div className="flex flex-wrap gap-2">
            <Button type="submit" loading={busy}>{draft.kind === 'resume' ? 'Submit BioData / Resume' : 'Submit for review'}</Button>
            <Button variant="outline" disabled={busy} onClick={() => setDraft(null)}>Cancel</Button>
          </div>
        </form>
      )}
      <ConfirmDialog open={Boolean(pendingDelete)} title="Delete this document?" description={pendingDelete?.original_name}
        confirmLabel="Delete document" tone="danger" loading={busy} onClose={() => setPendingDelete(null)} onConfirm={remove} />
    </div>
  );
}
