import { isPasswordSizeValid, passwordRequirements } from '@/utils/passwordPolicy';

export function PasswordChecklist({ password = '', label = 'Password requirements' }) {
  return (
    <ul aria-label={label} aria-live="polite" className="space-y-1 text-xs text-ink-muted">
      {passwordRequirements.map(([label, check]) => {
        const met = check(password);
        return (
          <li key={label} className={met ? 'text-emerald-700' : undefined}>
            <span aria-hidden="true">{met ? '✓' : '○'} </span>
            <span className="sr-only">{met ? 'Met: ' : 'Not met: '}</span>
            {label}
          </li>
        );
      })}
      {!isPasswordSizeValid(password) && <li className="text-red-700">Password must be at most 72 bytes and must not contain a null character.</li>}
    </ul>
  );
}
