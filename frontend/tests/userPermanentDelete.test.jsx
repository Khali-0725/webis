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
        full_name: 'Deleted Admin',
        email: 'deleted@example.com',
        role: params.role,
        role_label: params.role === 'admin' ? 'Admin' : 'Client',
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

    await user.selectOptions(screen.getByRole('combobox', { name: 'Filter by status' }), 'trash');
    await screen.findByText('Deleted Admin');
    await user.click(screen.getByRole('button', { name: 'Delete permanently Deleted Admin' }));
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

    await user.selectOptions(screen.getByRole('combobox', { name: 'Filter by status' }), 'trash');
    await screen.findByText('Deleted Admin');
    await user.click(screen.getByRole('button', { name: 'Delete permanently Deleted Admin' }));
    await user.type(screen.getByLabelText('Type DELETE to confirm'), 'DELETE');
    await user.click(screen.getByRole('button', { name: 'Confirm permanent deletion' }));

    expect(await screen.findByText(/Unable to delete this account/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Restore Deleted Admin' })).toBeInTheDocument();
  });

  it.each(['admin', 'super_admin'])('keeps the remaining account actions for %s', async (role) => {
    setSession(makeUser({ role }));
    userApi.list.mockResolvedValue({
      items: [
        { id: 2, full_name: 'Target User', email: 'target@example.com', role: role === 'admin' ? 'client' : 'admin', role_label: 'Target Role', status: 'active', status_label: 'Active' },
        { id: 1, full_name: 'Demo Client', email: 'admin@example.com', role, role_label: 'Administrator', status: 'active', status_label: 'Active' },
      ],
      meta: { current_page: 1, last_page: 1 },
    });
    renderWithProviders(<UserListPage />);

    const suspend = await screen.findByRole('button', { name: 'Suspend Target User' });
    const labels = (select) => Array.from(select.options, (option) => option.textContent);
    const expectedRoles = role === 'admin' ? ['Client', 'Service Provider'] : ['Admin'];
    expect(labels(screen.getByRole('combobox', { name: 'Filter by role' }))).toEqual(expectedRoles);
    expect(labels(screen.getByRole('combobox', { name: 'Filter by status' }))).toEqual(['Active', 'Trash']);
    expect(screen.queryByRole('button', { name: 'Flag Target User' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Terminate Target User' })).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Edit Target User' })).toBeEnabled();
    expect(screen.getByRole('button', { name: 'Delete Target User' })).toBeEnabled();
    expect(screen.queryByRole('button', { name: 'Delete Demo Client' })).not.toBeInTheDocument();
    const user = userEvent.setup();
    await user.click(screen.getByRole('button', { name: 'Edit Target User' }));
    expect(labels(screen.getByRole('combobox', { name: 'Role' }))).toEqual(expectedRoles);
    await user.click(screen.getByRole('button', { name: 'Cancel' }));
    await user.click(suspend);
    expect(screen.getByRole('dialog', { name: 'Suspend Target User?' })).toBeInTheDocument();
  });

  it('confirms unsuspension before calling the existing activation endpoint', async () => {
    setSession(makeUser({ role: 'admin' }));
    userApi.activate.mockResolvedValue(null);
    userApi.list.mockResolvedValue({
      items: [{ id: 2, full_name: 'Paused Client', role: 'client', role_label: 'Client', status: 'suspended', status_label: 'Suspended' }],
      meta: { last_page: 1 },
    });
    renderWithProviders(<UserListPage />);
    const user = userEvent.setup();
    const action = await screen.findByRole('button', { name: 'Unsuspend Paused Client' });
    expect(action.querySelector('svg')).toBeInTheDocument();
    await user.click(action);
    expect(userApi.activate).not.toHaveBeenCalled();
    await user.click(screen.getByRole('button', { name: 'Unsuspend account' }));
    await waitFor(() => expect(userApi.activate).toHaveBeenCalledWith(2));
  });

  it('allows an Administrator to open Trash and restore without permanent deletion', async () => {
    setSession(makeUser({ role: 'admin' }));
    renderWithProviders(<UserListPage />);

    await userEvent.setup().selectOptions(screen.getByRole('combobox', { name: 'Filter by status' }), 'trash');
    expect(await screen.findByRole('button', { name: /Restore/ })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Delete permanently/ })).not.toBeInTheDocument();
  });
});
