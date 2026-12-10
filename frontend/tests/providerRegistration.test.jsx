import { expect, it } from 'vitest';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import RegisterPage from '@/pages/auth/RegisterPage';
import { renderWithProviders } from './utils';

it('shows the standard signup fields without a provider agreement or document uploads', async () => {
  const user = userEvent.setup();
  const { container } = renderWithProviders(<RegisterPage />);

  await user.click(screen.getByRole('button', { name: /I offer a service/i }));

  expect(screen.queryByText(/Provider Agreement/i)).not.toBeInTheDocument();
  expect(screen.getByRole('checkbox', { name: /terms of use/i })).toBeInTheDocument();
  expect(screen.getByRole('textbox', { name: 'First Name' })).toBeInTheDocument();
  expect(container.querySelector('input[type="file"]')).toBeNull();
  expect(screen.queryByRole('button', { name: /add certificate|upload/i })).not.toBeInTheDocument();
});
