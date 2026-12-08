/** Exercises the provider service activation behavior with Vitest and local fixtures or mocked dependencies. */

import { describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import ServiceListPage from '@/pages/provider/services/ServiceListPage';
import { providerApi } from '@/services/api/providerApi';
import { renderWithProviders } from './utils';

vi.mock('@/services/api/providerApi', () => ({ providerApi: {
  listMyServices: vi.fn(), getMyProfile: vi.fn(), publishService: vi.fn(),
  deactivateService: vi.fn(), restoreService: vi.fn(), deleteService: vi.fn(),
} }));

describe('inactive service activation', () => {
  it('explains paused publication and reactivates through the accessible icon action', async () => {
    providerApi.getMyProfile.mockResolvedValue({ verification_status: 'approved' });
    providerApi.listMyServices.mockResolvedValue({ items: [{ id: 7, title: 'Pipe repair', is_published: true, is_active: false, pricing_type: 'fixed', price: 500 }], meta: null });
    providerApi.publishService.mockResolvedValue({ id: 7, is_active: true });
    const user = userEvent.setup();
    renderWithProviders(<ServiceListPage />);
    expect(await screen.findByText('Publication paused')).toBeInTheDocument();
    expect(screen.queryByText('Published')).not.toBeInTheDocument();
    const activate = screen.getByRole('button', { name: 'Activate Pipe repair' });
    expect(activate).toHaveAttribute('title', 'Activate Pipe repair');
    expect(activate.querySelector('path')?.getAttribute('d')).toContain('l3 3 5-6');
    await user.click(activate);
    await waitFor(() => expect(providerApi.publishService).toHaveBeenCalledTimes(1));
    expect(providerApi.publishService.mock.calls[0][0]).toBe(7);
  });

  it('uses the deactivation icon for an active service and calls the correct endpoint', async () => {
    providerApi.getMyProfile.mockResolvedValue({ verification_status: 'approved' });
    providerApi.listMyServices.mockResolvedValue({ items: [{ id: 8, title: 'Painting', is_published: true, is_active: true, pricing_type: 'fixed', price: 600 }], meta: null });
    providerApi.deactivateService.mockResolvedValue({ id: 8, is_active: false });
    renderWithProviders(<ServiceListPage />);
    const action = await screen.findByRole('button', { name: 'Deactivate Painting' });
    expect(action.querySelector('path')?.getAttribute('d')).toContain('l6 6');
    await userEvent.setup().click(action);
    await waitFor(() => expect(providerApi.deactivateService.mock.calls.at(-1)[0]).toBe(8));
  });

});
