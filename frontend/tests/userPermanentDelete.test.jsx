/** Exercises the user permanent delete behavior with Vitest and local fixtures or mocked dependencies. */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import UserListPage from '@/pages/admin/users/UserListPage';
import { userApi } from '@/services/api/admin/userApi';
import { publicApi } from '@/services/api/publicApi';
import { makeUser, renderWithProviders, resetSession, setSession } from './utils';

vi.mock('@/services/api/admin/userApi', () => ({
  userApi: { list: vi.fn(), restore: vi.fn(), permanentRemove: vi.fn(), activate: vi.fn() },
}));
vi.mock('@/services/api/publicApi', () => ({
  publicApi: { listBarangays: vi.fn() },
}));

describe('super administrator user archive', () => {
  beforeEach(() => {
    resetSession();
    vi.clearAllMocks();
    setSession(makeUser({ role: 'super_admin' }));
    publicApi.listBarangays.mockResolvedValue([]);
    userApi.list.mockImplementation(async (params) => ({
      items: params.trashed === 'only' ? [{
        id: 2,
        full_name: 'Deleted Provider',
        email: 'deleted@example.com',
        role: params.role || 'admin',
        role_label: 'Service Provider',
        status_label: 'Active',
        deleted_at: '2026-10-22T00:00:00+08:00',
      }] : [],
      meta: { current_page: 1, last_page: 1 },
    }));
  });

  it('requires typing DELETE before permanently deleting a trashed account', async () => {
    const user = userEvent.setup();
    userApi.permanentRemove.mockResolvedValue(null);
    renderWithProviders(<UserListPage />);

    await user.click(screen.getByRole('button', { name: 'Trash' }));
    await screen.findByText('Deleted Provider');
    await user.click(screen.getByRole('button', { name: 'Delete permanently Deleted Provider' }));
    expect(userApi.permanentRemove).not.toHaveBeenCalled();
    expect(screen.getByRole('button', { name: 'Confirm permanent deletion' })).toBeDisabled();
    await user.type(screen.getByLabelText('Type DELETE to confirm'), 'delete');
    expect(screen.getByRole('button', { name: 'Confirm permanent deletion' })).toBeDisabled();
    await user.clear(screen.getByLabelText('Type DELETE to confirm'));
    await user.type(screen.getByLabelText('Type DELETE to confirm'), 'DELETE');
    await user.click(screen.getByRole('button', { name: 'Confirm permanent deletion' }));
    await waitFor(() => expect(userApi.permanentRemove).toHaveBeenCalledExactlyOnceWith(2, 'DELETE'));
  });

  it('keeps the confirmation open when deletion fails', async () => {
    const user = userEvent.setup();
    userApi.permanentRemove.mockRejectedValue({
      message: 'Unable to delete this account.',
    });
    renderWithProviders(<UserListPage />);

    await user.click(screen.getByRole('button', { name: 'Trash' }));
    await screen.findByText('Deleted Provider');
    await user.click(screen.getByRole('button', { name: 'Delete permanently Deleted Provider' }));
    await user.type(screen.getByLabelText('Type DELETE to confirm'), 'DELETE');
    await user.click(screen.getByRole('button', { name: 'Confirm permanent deletion' }));

    expect(await screen.findByText(/Unable to delete this account/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Restore Deleted Provider' })).toBeInTheDocument();
  });

  it.each(['admin', 'super_admin'])('keeps the remaining account actions for %s', async (role) => {
    setSession(makeUser({ role }));
    userApi.list.mockResolvedValue({
      items: [
        { id: 2, full_name: 'Target User', email: 'target@example.com', role: role === 'admin' ? 'client' : 'admin', role_label: 'Client', status: 'active', status_label: 'Active' },
        { id: 1, full_name: 'Demo Client', email: 'admin@example.com', role, role_label: 'Administrator', status: 'active', status_label: 'Active' },
      ],
      meta: { current_page: 1, last_page: 1 },
    });
    renderWithProviders(<UserListPage />);

    const suspend = await screen.findByRole('button', { name: 'Suspend Target User' });
    expect(screen.queryByRole('button', { name: 'Flag Target User' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Terminate Target User' })).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Edit Target User' })).toBeEnabled();
    expect(screen.getByRole('button', { name: 'Delete Target User' })).toBeEnabled();
    if (role === 'admin') expect(screen.getByRole('button', { name: 'Delete Demo Client' })).toBeDisabled();
    else expect(screen.queryByRole('button', { name: 'Delete Demo Client' })).not.toBeInTheDocument();
    await userEvent.setup().click(suspend);
    expect(screen.getByRole('dialog', { name: 'Suspend Target User?' })).toBeInTheDocument();
  });

  it('confirms unsuspension before calling the existing activation endpoint', async () => {
    setSession(makeUser({ role: 'admin' }));
    userApi.activate.mockResolvedValue(null);
    userApi.list.mockResolvedValue({
      items: [{ id: 2, full_name: 'Paused Provider', role_label: 'Provider', status: 'suspended', status_label: 'Suspended' }],
      meta: { last_page: 1 },
    });
    renderWithProviders(<UserListPage />);
    const user = userEvent.setup();
    const action = await screen.findByRole('button', { name: 'Unsuspend Paused Provider' });
    expect(action.querySelector('svg')).toBeInTheDocument();
    await user.click(action);
    expect(userApi.activate).not.toHaveBeenCalled();
    await user.click(screen.getByRole('button', { name: 'Unsuspend account' }));
    await waitFor(() => expect(userApi.activate).toHaveBeenCalledWith(2));
  });

  it('offers management for clients and protects historical terminated records', async () => {
    userApi.list.mockResolvedValue({
      items: [
        { id: 2, full_name: 'Example Client', role: 'client', role_label: 'Client', status: 'active', status_label: 'Active' },
        { id: 3, full_name: 'Historical Client', role: 'client', role_label: 'Client', status: 'terminated', status_label: 'Terminated' },
      ],
      meta: { last_page: 1 },
    });
    renderWithProviders(<UserListPage />);

    const optionLabels = (name) => Array.from(screen.getByRole('combobox', { name }).options, (option) => option.textContent);
    expect(optionLabels('Filter by role')).toEqual(['All Roles', 'Client', 'Provider', 'Admin']);
    expect(optionLabels('Filter by status')).toEqual(['All Statuses', 'Active', 'Suspended']);
    expect(await screen.findByText('View only')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Edit Example Client' })).toBeEnabled();
    expect(screen.queryByRole('button', { name: 'Edit Historical Client' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Delete Historical Client' })).not.toBeInTheDocument();
  });

  it('gives Admin the same Trash control with scoped filters and without permanent deletion', async () => {
    setSession(makeUser({ role: 'admin' }));
    renderWithProviders(<UserListPage />);

    const optionLabels = (name) => Array.from(screen.getByRole('combobox', { name }).options, (option) => option.textContent);
    expect(optionLabels('Filter by role')).toEqual(['Client', 'Service Provider']);
    expect(optionLabels('Filter by status')).toEqual(['Active', 'Suspended']);
    expect(screen.getByRole('button', { name: 'Active' })).toHaveAttribute('aria-pressed', 'true');
    await userEvent.setup().click(screen.getByRole('button', { name: 'Trash' }));
    expect(await screen.findByRole('button', { name: 'Restore Deleted Provider' })).toBeInTheDocument();
    expect(userApi.list).toHaveBeenCalledWith(expect.objectContaining({ trashed: 'only' }));
    expect(screen.queryByRole('button', { name: /Delete permanently/ })).not.toBeInTheDocument();
  });
});
