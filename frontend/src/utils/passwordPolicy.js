import { z } from 'zod';

export const passwordRequirements = [
  ['At least 8 characters', (value) => [...value].length >= 8],
  ['At least one uppercase letter', (value) => /[A-Z]/.test(value)],
  ['At least one lowercase letter', (value) => /[a-z]/.test(value)],
  ['At least one number', (value) => /[0-9]/.test(value)],
  ['At least one special character', (value) => /[\p{P}\p{S}]/u.test(value)],
];

export const passwordHint = 'Use at least 8 characters with an uppercase letter, a lowercase letter, a number, and a special character.';

export const isPasswordSizeValid = (value) => new TextEncoder().encode(value).length <= 72 && !value.includes('\0');

export const strongPassword = z.string().superRefine((value, context) => {
  for (const [label, check] of passwordRequirements) {
    if (!check(value)) {
      context.addIssue({ code: z.ZodIssueCode.custom, message: 'Password must contain ' + label.toLowerCase() + '.' });
    }
  }
  if (!isPasswordSizeValid(value)) {
    context.addIssue({ code: z.ZodIssueCode.custom, message: 'Password must be at most 72 bytes and must not contain a null character.' });
  }
});
