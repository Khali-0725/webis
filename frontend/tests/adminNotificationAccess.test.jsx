import { afterEach, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { AppRoutes } from '@/routes';
import { notificationApi } from '@/services/api/notificationApi';
import { makeUser, renderWithProviders, resetSession, setSession } from './utils';

vi.mock('@/services/api/notificationApi', () => ({
  notificationApi: { list: vi.fn(), markRead: vi.fn() },
}));

afterEach(() => {
  resetSession();
  vi.clearAllMocks();
});

it('denies the old Admin audit URL and omits the sidebar link', async () => {
  setSession(makeUser({ role: 'admin', home_path: '/admin/dashboard' }));
  renderWithProviders(<AppRoutes />, { route: '/admin/audit-logs?user_id=2' });
  expect(await screen.findByRole('heading', { name: 'Page not found' }, { timeout: 5000 })).toBeInTheDocument();
  expect(screen.queryByRole('link', { name: 'Audit Logs' })).not.toBeInTheDocument();
});

it('opens Super Admin notification details, marks them read, and updates the bell', async () => {
  setSession(makeUser({ role: 'super_admin', home_path: '/admin/dashboard' }));
  const item = {
    id: 'notice-1',
    created_at: '2026-12-09T04:30:00Z',
    data: { message: 'Jamie Reyes changed their password.' },
  };
  let readAt = null;
  notificationApi.list.mockImplementation(async () => ({
    items: [{ ...item, read_at: readAt }],
    meta: { unread_count: readAt ? 0 : 1, current_page: 1, last_page: 1 },
  }));
  notificationApi.markRead.mockImplementation(async () => { readAt = item.created_at; });
  renderWithProviders(<AppRoutes />, { route: '/admin/notifications' });

  const bell = await screen.findByRole('link', { name: /Notifications, 1 updates/ }, { timeout: 5000 });
  expect(bell).toHaveAttribute('href', '/admin/notifications');
  expect(screen.queryByRole('link', { name: 'View messages' })).not.toBeInTheDocument();

  const notification = await screen.findByText(item.data.message);
  await userEvent.click(notification);
  expect(notification.closest('details')).toHaveAttribute('open');
  expect(notification.closest('details')).toHaveTextContent(/12:30/);
  expect(await screen.findByRole('link', { name: 'Notifications' })).toBeInTheDocument();
  expect(notificationApi.markRead).toHaveBeenCalledTimes(1);
  expect(notificationApi.markRead.mock.calls[0][0]).toBe(item.id);
});
