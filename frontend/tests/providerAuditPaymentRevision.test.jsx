/** Exercises the provider audit payment revision behavior with Vitest and local fixtures or mocked dependencies. */

import { useState } from 'react';
import { expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { Sidebar } from '@/components/layout/Sidebar';
import { DecisionReasonFields } from '@/components/ui/DecisionReasonFields';
import PaymentMethodsPage from '@/pages/provider/payment-methods/PaymentMethodsPage';
import { paymentMethodApi } from '@/services/api/paymentMethodApi';
import { makeUser, renderWithProviders, setSession } from './utils';

vi.mock('@/services/api/paymentMethodApi', () => ({
  paymentMethodApi: { information: vi.fn(), saveInformation: vi.fn() },
}));

/**
 * Renders the reason harness component.
 */
function ReasonHarness() {
  const [category, setCategory] = useState('');
  const [reason, setReason] = useState('');
  return <DecisionReasonFields category={category} onCategory={setCategory} reason={reason} onReason={setReason} />;
}

it('only shows and requires a suspension explanation for Others', async () => {
  const user = userEvent.setup();
  renderWithProviders(<ReasonHarness />);
  await user.selectOptions(screen.getByRole('combobox', { name: /Reason/ }), 'policy_breach');
  expect(screen.queryByLabelText(/Additional explanation/)).not.toBeInTheDocument();
  await user.selectOptions(screen.getByRole('combobox', { name: /Reason/ }), 'other');
  expect(screen.getByLabelText(/Additional explanation/)).toBeRequired();
  await user.selectOptions(screen.getByRole('combobox', { name: /Reason/ }), 'misconduct');
  expect(screen.queryByLabelText(/Additional explanation/)).not.toBeInTheDocument();
});

it('links providers to Audit Logs and omits the menu for Super Admin', () => {
  setSession(makeUser({ role: 'provider' }));
  const page = renderWithProviders(<Sidebar />);
  expect(screen.getByRole('link', { name: 'Audit Logs' })).toHaveAttribute('href', '/provider/audit-logs');
  expect(screen.getByRole('link', { name: 'Payment Information' })).toBeInTheDocument();
  expect(screen.queryByText('Account Activity')).not.toBeInTheDocument();
  page.unmount();
  setSession(makeUser({ role: 'super_admin' }));
  renderWithProviders(<Sidebar />);
  expect(screen.queryByRole('link', { name: 'Audit Logs' })).not.toBeInTheDocument();
  expect(screen.getByRole('link', { name: 'Bookings' })).toBeInTheDocument();
});

it('preloads and saves payment information without type or default controls', async () => {
  paymentMethodApi.information.mockResolvedValue({ account_name: 'Demo Provider', account_number: '09171234567' });
  paymentMethodApi.saveInformation.mockResolvedValue({ account_name: 'Demo Provider', account_number: '09179999999' });
  renderWithProviders(<PaymentMethodsPage />);
  const number = await screen.findByLabelText(/Account Number/);
  expect(number).toHaveValue('09171234567');
  expect(screen.queryByRole('combobox')).not.toBeInTheDocument();
  expect(screen.queryByRole('checkbox')).not.toBeInTheDocument();
  fireEvent.change(number, { target: { value: '09179999999' } });
  await userEvent.setup().click(screen.getByRole('button', { name: 'Save payment information' }));
  await waitFor(() => expect(paymentMethodApi.saveInformation.mock.calls[0]?.[0]).toMatchObject({
    account_name: 'Demo Provider', account_number: '09179999999',
  }));
});
