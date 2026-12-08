import { Input } from '@/components/ui/Input';
import { Select } from '@/components/ui/Select';
import { Button } from '@/components/ui/Button';

export const certificateTypes = [
  { value: 'tesda', label: 'TESDA Certificate' },
  { value: 'prc', label: 'PRC License or Certificate' },
  { value: 'training', label: 'Training Certificate' },
  { value: 'other_certificate', label: 'Other Professional Certificate' },
];

export const providerDocumentAccept = '.pdf,.jpg,.jpeg,.png';

export function RegistrationDocuments({ certificates, setCertificates, setResume, errors }) {
  const change = (index, patch) => setCertificates(certificates.map((row, at) => at === index ? { ...row, ...patch } : row));

  return (
    <fieldset className="space-y-3 rounded-lg border border-line p-3">
      <legend className="px-1 text-sm font-semibold text-ink">Optional provider documents</legend>
      <p className="text-xs text-ink-muted">PDF, JPG, or PNG, up to 4 MB per file during registration. You can upload later from Provider Verification.</p>
      {errors && <p role="alert" className="text-sm text-red-700">{errors}</p>}
      {certificates.map(({ id, type }, index) => (
        <div key={id} className="grid gap-2 rounded-lg bg-navy-50 p-3 sm:grid-cols-2">
          <Select label={'Certificate type ' + (index + 1)} value={type} options={certificateTypes}
            onChange={(event) => change(index, { type: event.target.value })} />
          <Input label={'Certificate file ' + (index + 1)} type="file" accept={providerDocumentAccept}
            onChange={(event) => change(index, { file: event.target.files?.[0] })} />
          <Button size="sm" variant="outline" className="justify-self-start"
            onClick={() => setCertificates(certificates.filter((row) => row.id !== id))}>Remove certificate</Button>
        </div>
      ))}
      <Button size="sm" variant="outline" disabled={certificates.length >= 5}
        onClick={() => setCertificates([...certificates, { id: crypto.randomUUID(), type: 'tesda' }])}>
        Add certificate
      </Button>
      <Input label="BioData / Resume (optional)" type="file" accept={providerDocumentAccept}
        onChange={(event) => setResume(event.target.files?.[0])} />
    </fieldset>
  );
}
