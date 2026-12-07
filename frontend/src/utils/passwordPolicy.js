/** Collects password policy helpers so screens can reuse the same behavior. */

import { z } from 'zod';

export const passwordHint = 'Use at least 8 characters, including an uppercase letter, a number, and a special character.';
export const strongPassword = z.string().min(8, 'Use at least 8 characters.')
  .regex(/\p{Lu}/u, 'Include at least one uppercase letter.')
  .regex(/[0-9]/, 'Include at least one number.')
  .regex(/[\p{P}\p{S}]/u, 'Include at least one special character.');
