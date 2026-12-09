import { expect, it } from 'vitest';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import RegisterPage from '@/pages/auth/RegisterPage';
import { renderWithProviders } from './utils';

it('checks both client passwords live and keeps visibility toggles independent', async () => {
  const user = userEvent.setup();
  renderWithProviders(<RegisterPage />);

  const password = screen.getByLabelText(/^Password/i, { selector: 'input' });
  const confirmation = screen.getByLabelText(/^Confirm Password/i, { selector: 'input' });
  const requirements = screen.getByRole('list', { name: 'Password requirements' });
  const confirmationRequirements = screen.getByRole('list', { name: 'Confirm Password requirements' });
  const submit = screen.getByRole('button', { name: 'Create account' });

  expect(screen.queryByText(/Use at least 8 characters with/)).not.toBeInTheDocument();
  expect(within(requirements).getAllByText('Not met:')).toHaveLength(5);
  expect(within(confirmationRequirements).getAllByText('Not met:')).toHaveLength(5);

  await user.type(password, 'Password123!');
  expect(within(requirements).getAllByText('Met:')).toHaveLength(5);
  expect(submit).toBeDisabled();

  await user.type(confirmation, 'Different123');
  expect(within(confirmationRequirements).getAllByText('Met:')).toHaveLength(4);
  expect(submit).toBeDisabled();
  await user.type(confirmation, '!');
  expect(within(confirmationRequirements).getAllByText('Met:')).toHaveLength(5);
  expect(screen.getByText('Passwords do not match.')).toBeInTheDocument();
  expect(submit).toBeDisabled();

  await user.clear(confirmation);
  await user.type(confirmation, 'Password123!');
  expect(screen.getByText('Passwords match.')).toBeInTheDocument();
  expect(submit).toBeEnabled();

  await user.click(screen.getByRole('button', { name: 'Show Password' }));
  expect(password).toHaveAttribute('type', 'text');
  expect(confirmation).toHaveAttribute('type', 'password');
  await user.click(screen.getByRole('button', { name: 'Show Confirm Password' }));
  await user.click(screen.getByRole('button', { name: 'Hide Password' }));
  expect(password).toHaveAttribute('type', 'password');
  expect(confirmation).toHaveAttribute('type', 'text');
});

it('preserves the provider password hint and single checklist', async () => {
  const user = userEvent.setup();
  renderWithProviders(<RegisterPage />);
  await user.click(screen.getByRole('button', { name: /I offer a service/i }));

  expect(screen.getByText(/Use at least 8 characters with/)).toBeInTheDocument();
  expect(screen.getByRole('list', { name: 'Password requirements' })).toBeInTheDocument();
  expect(screen.queryByRole('list', { name: 'Confirm Password requirements' })).not.toBeInTheDocument();
});
