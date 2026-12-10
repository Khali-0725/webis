import { afterEach, expect, it, vi } from 'vitest';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import ViolationListPage from '@/pages/admin/violations/ViolationListPage';
import { violationApi } from '@/services/api/admin/violationApi';
import { makeUser, renderWithProviders, resetSession, setSession } from './utils';

vi.mock('@/services/api/admin/violationApi', () => ({ violationApi: { list: vi.fn(), act: vi.fn() } }));

afterEach(() => {
  resetSession();
  vi.resetAllMocks();
});

function caseFor(id, expiry = null) {
  return {
    id, user: { id: 9, full_name: 'Jamie Reyes', chat_muted_until: expiry },
    admin_status: 'open', admin_status_label: 'Open', category_label: 'Phone number', severity: 'high',
  };
}

it('lets Admin choose a duration and shows the mute on all cases for the same user', async () => {
  setSession(makeUser({ role: 'admin' }));
  const input = userEvent.setup();
  let expiry = null;
  violationApi.list.mockImplementation(async () => ({ items: [caseFor(1, expiry), caseFor(2, expiry)] }));
  violationApi.act.mockImplementation(async () => { expiry = '2099-12-10T04:00:00Z'; });
  renderWithProviders(<ViolationListPage />);

  const buttons = await screen.findAllByRole('button', { name: 'Mute Jamie Reyes' });
  await input.click(buttons[0]);
  const dialog = screen.getByRole('dialog', { name: 'Mute user?' });
  const picker = within(dialog).getByRole('combobox', { name: 'Mute duration' });
  expect(Array.from(picker.options, (option) => option.textContent)).toEqual([
    '1 Hour', '6 Hours', '12 Hours', '24 Hours', '3 Days', '7 Days', 'Custom Duration',
  ]);
  await input.selectOptions(picker, 'custom');
  const confirm = within(dialog).getByRole('button', { name: 'Mute user' });
  expect(confirm).toBeDisabled();
  await input.type(within(dialog).getByRole('spinbutton', { name: 'Duration in hours' }), '5');
  await input.click(confirm);
  expect(await screen.findAllByText(/Muted until .*Philippine time/)).toHaveLength(2);
  expect(violationApi.act).toHaveBeenCalledWith(1, 'mute', { duration_hours: 5 });
  expect(screen.queryByRole('button', { name: 'Mute Jamie Reyes' })).not.toBeInTheDocument();
});

it('keeps the mute action out of the Super Admin list', async () => {
  setSession(makeUser({ role: 'super_admin' }));
  violationApi.list.mockResolvedValue({ items: [caseFor(1)] });
  renderWithProviders(<ViolationListPage />);
  expect(await screen.findByRole('link', { name: 'Jamie Reyes' })).toBeInTheDocument();
  expect(screen.queryByRole('button', { name: 'Mute Jamie Reyes' })).not.toBeInTheDocument();
});
