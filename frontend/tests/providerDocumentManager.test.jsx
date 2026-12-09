import { expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { ProviderDocumentManager } from '@/components/verification/ProviderDocumentManager';
import { verificationApi } from '@/services/api/verificationApi';

vi.mock('@/services/api/verificationApi', () => ({
  verificationApi: { uploadDocument: vi.fn(), deleteDocument: vi.fn() },
}));

it('replaces the current résumé and shows independent certificate review status', async () => {
  verificationApi.uploadDocument.mockResolvedValue({});
  const refresh = vi.fn();
  render(<ProviderDocumentManager documents={[
    { id: 2, document_type: 'other', document_subtype: 'resume', original_name: 'old.pdf', status: 'pending' },
    { id: 3, document_type: 'skill_certificate', document_subtype: 'tesda', original_name: 'certificate.pdf', status: 'approved' },
  ]} onChange={refresh} onView={vi.fn()} />);
  const user = userEvent.setup();

  expect(screen.getByText('TESDA Certificate')).toBeInTheDocument();
  expect(screen.getByText('Verified')).toBeInTheDocument();
  expect(screen.getByText('Submitted', { exact: true })).toBeInTheDocument();
  expect(screen.queryByText('Pending Review')).not.toBeInTheDocument();
  await user.click(screen.getByRole('button', { name: 'Replace old.pdf' }));
  await user.upload(screen.getByLabelText(/Document file/), new File(['%PDF'], 'updated.pdf', { type: 'application/pdf' }));
  fireEvent.submit(screen.getByRole('button', { name: 'Submit BioData / Resume' }).form);
  await waitFor(() => expect(refresh).toHaveBeenCalled());
  const form = verificationApi.uploadDocument.mock.calls[0][0];
  expect(form.get('document_subtype')).toBe('resume');
  expect(form.get('replace_id')).toBe('2');
  expect(form.get('document').name).toBe('updated.pdf');
});

it('shows both optional document sections as not submitted when empty', () => {
  render(<ProviderDocumentManager documents={[]} />);

  expect(screen.getAllByText(/^Not Submitted\./)).toHaveLength(2);
  expect(screen.getByRole('button', { name: 'Upload certificate' })).toBeInTheDocument();
  expect(screen.getByRole('button', { name: 'Upload BioData / Resume' })).toBeInTheDocument();
});
