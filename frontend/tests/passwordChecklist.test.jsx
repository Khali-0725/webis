import { useState } from 'react';
import { expect, it } from 'vitest';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { PasswordChecklist } from '@/components/ui/PasswordChecklist';
import { strongPassword } from '@/utils/passwordPolicy';

it('rejects each missing requirement and accepts a complete password', () => {
  for (const value of ['Ab1!', 'password123!', 'PASSWORD123!', 'Password!', 'Password123']) {
    expect(strongPassword.safeParse(value).success).toBe(false);
  }
  expect(strongPassword.safeParse('Password123!').success).toBe(true);
});

it('updates the accessible checklist as the password changes', async () => {
  function Form() {
    const [password, setPassword] = useState('');
    return <><label>Password<input value={password} onChange={(event) => setPassword(event.target.value)} /></label><PasswordChecklist password={password} /></>;
  }
  render(<Form />);
  const checklist = within(screen.getByRole('list', { name: 'Password requirements' }));
  const user = userEvent.setup();
  await user.type(screen.getByRole('textbox', { name: 'Password' }), 'PASSWORD123!');
  expect(checklist.getByText('At least one lowercase letter').closest('li')).toHaveTextContent('Not met:');
  await user.type(screen.getByRole('textbox', { name: 'Password' }), 'a');
  for (const item of checklist.getAllByRole('listitem')) expect(item).not.toHaveTextContent('Not met:');
});
