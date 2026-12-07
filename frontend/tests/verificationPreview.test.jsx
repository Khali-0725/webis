/** Exercises the verification preview behavior with Vitest and local fixtures or mocked dependencies. */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { api } from '@/services/api/client';
import AdminVerificationPage from '@/pages/admin/verification/VerificationPage';
import ProviderVerificationPage from '@/pages/provider/verification/VerificationPage';
import { makeUser, renderWithProviders, resetSession, setSession } from './utils';

const document = {
  id: 1,
  document_type: 'government_id',
  original_name: 'government-id.jpg',
  preview_url: '/api/files/verification-document/1',
  status: 'approved',
};

const profile = {
  id: 2,
  business_name: null,
  owner_name: 'Joshua Apilado',
  verification_status: 'pending',
  rejection_reason: null,
  required_documents: { government_id_front: 'approved', government_id_back: 'missing', selfie_with_id: 'missing', barangay_clearance: 'missing' },
  documents: [document],
};

/**
 * Handles api response for verification preview. Receives data, meta.
 */
const apiResponse = (data, meta) => ({ data: { success: true, data, meta } });
let originalCreateObjectURL;
let originalRevokeObjectURL;

beforeEach(() => {
  resetSession();
  originalCreateObjectURL = URL.createObjectURL;
  originalRevokeObjectURL = URL.revokeObjectURL;
  URL.createObjectURL = vi.fn(() => 'blob:verification-preview');
  URL.revokeObjectURL = vi.fn();
});

afterEach(() => {
  URL.createObjectURL = originalCreateObjectURL;
  URL.revokeObjectURL = originalRevokeObjectURL;
  vi.restoreAllMocks();
});

describe('verification document preview', () => {
  it('shows an admin the private image and explains missing verification documents', async () => {
    setSession(makeUser({ role: 'admin' }));
    const get = vi.spyOn(api, 'get').mockImplementation((path, options) => {
      if (path === '/admin/verification/documents') {
        return Promise.resolve(apiResponse([], { counts: { pending: 0, verified: 1, unverified: 1, rejected: 0 } }));
      }
      if (path === '/admin/verification/providers') {
        return Promise.resolve(apiResponse([profile], { current_page: 1, last_page: 1 }));
      }
      if (path === '/files/verification-document/1' && options?.responseType === 'blob') {
        return Promise.resolve({ data: new Blob(['image'], { type: 'image/jpeg' }) });
      }
      return Promise.reject(new Error(`Unexpected request: ${path}`));
    });
    const user = userEvent.setup();
    renderWithProviders(<AdminVerificationPage />);

    await user.click(screen.getByRole('tab', { name: /Unverified/ }));
    expect(await screen.findByText('Joshua Apilado')).toBeInTheDocument();
    expect(screen.getByText(/selfie with id.*missing/i)).toBeInTheDocument();
    expect(screen.getByText(/both id sides.*selfie with id.*proof of address/i)).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'View government-id.jpg' }));

    expect(await screen.findByRole('img', { name: 'government-id.jpg' })).toHaveAttribute('src', 'blob:verification-preview');
    expect(get).toHaveBeenCalledWith('/files/verification-document/1', { responseType: 'blob' });
    await user.click(screen.getByRole('button', { name: 'Close' }));
    expect(URL.revokeObjectURL).toHaveBeenCalledWith('blob:verification-preview');
  });

  it('sends the reason to the decline endpoint after confirmation', async () => {
    setSession(makeUser({ role: 'admin' }));
    vi.spyOn(api, 'get').mockImplementation(async (path) => {
      if (path === '/admin/verification/documents') {
        return apiResponse([{ ...document, status: 'pending' }], { counts: { pending: 1 } });
      }
      return apiResponse([{ ...profile, documents: [{ ...document, status: 'pending' }] }], { last_page: 1 });
    });
    const patch = vi.spyOn(api, 'patch').mockResolvedValue(apiResponse(null));
    renderWithProviders(<AdminVerificationPage />);
    const user = userEvent.setup();

    await user.click(await screen.findByRole('button', { name: 'Decline government-id.jpg' }));
    await user.selectOptions(screen.getByRole('combobox', { name: /Reason/ }), 'other');
    await user.type(screen.getByLabelText(/Additional explanation/), 'The uploaded image is unreadable.');
    await user.click(screen.getByRole('button', { name: 'Decline', exact: true }));

    expect(patch).toHaveBeenCalledWith('/admin/verification/documents/1/reject', { reason_category: 'other', reason: 'The uploaded image is unreadable.' });
    expect(await screen.findByText('Document rejected with the recorded reason.')).toBeInTheDocument();
  });

  it('shows the provider a PDF preview without direct file navigation', async () => {
    setSession(makeUser({ role: 'provider' }));
    vi.spyOn(api, 'get').mockImplementation((path, options) => {
      if (path === '/provider/verification') {
        return Promise.resolve(apiResponse({ verification_status: 'pending', rejection_reason: null, documents: [{ ...document, original_name: 'certificate.pdf', document_type: 'skill_certificate' }] }));
      }
      if (path === '/files/verification-document/1' && options?.responseType === 'blob') {
        return Promise.resolve({ data: new Blob(['%PDF-test'], { type: 'application/pdf' }) });
      }
      return Promise.reject(new Error(`Unexpected request: ${path}`));
    });
    const user = userEvent.setup();
    renderWithProviders(<ProviderVerificationPage />);

    await user.click(await screen.findByRole('button', { name: 'View certificate.pdf' }));
    expect(await screen.findByTitle('certificate.pdf')).toHaveAttribute('src', 'blob:verification-preview');
  });

  it('shows a readable error when the signed-in file request fails', async () => {
    setSession(makeUser({ role: 'admin' }));
    vi.spyOn(api, 'get').mockImplementation((path) => {
      if (path === '/admin/verification/documents') {
        return Promise.resolve(apiResponse([], { counts: { pending: 0, verified: 1, unverified: 1, rejected: 0 } }));
      }
      if (path === '/admin/verification/providers') {
        return Promise.resolve(apiResponse([profile], { current_page: 1, last_page: 1 }));
      }
      return Promise.reject({ message: 'This document could not be opened.' });
    });
    const user = userEvent.setup();
    renderWithProviders(<AdminVerificationPage />);

    await user.click(screen.getByRole('tab', { name: /Unverified/ }));
    await user.click(await screen.findByRole('button', { name: 'View government-id.jpg' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('This document could not be opened.');
  });
});
