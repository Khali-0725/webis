/** Provides the reusable decision reason fields component used by SERBISYOLINK screens. */

import { Input } from '@/components/ui/Input';
import { Select } from '@/components/ui/Select';

export const ACCOUNT_REASONS = [
  ['misconduct', 'Misconduct'], ['misrepresentation', 'Misrepresentation'], ['service_issue', 'Service issue'],
  ['payment_issue', 'Payment issue'], ['policy_breach', 'Violation of platform policies'],
];

export const VERIFICATION_REASONS = [
  ['unreadable', 'Document is unreadable'], ['incomplete', 'Document is incomplete'],
  ['expired', 'Document has expired'], ['mismatch', 'Document does not match the submitted information'],
];

export const PAYMENT_REASONS = [
  ['amount_mismatch', 'Amount does not match'], ['unreadable_proof', 'Payment proof is unreadable'],
  ['unmatched_reference', 'Payment reference could not be verified'],
];

export const APPEAL_REASONS = [
  ['new_evidence', 'New evidence supports the appeal'], ['decision_corrected', 'Original decision corrected'],
  ['insufficient_evidence', 'Insufficient evidence to overturn the decision'], ['decision_upheld', 'Original decision upheld'],
];

/**
 * Renders the decision reason fields component. Receives category, onCategory, reason,
 * onReason, options, maxLength.
 */
export function DecisionReasonFields({ category, onCategory, reason, onReason, options = ACCOUNT_REASONS, maxLength = 1000 }) {
  return (
    <>
      <Select label="Reason" required value={category} onChange={(event) => {
        onCategory(event.target.value);
        onReason('');
      }} options={[
        { value: '', label: 'Select a reason' },
        ...options.map(([value, label]) => ({ value, label })),
        { value: 'other', label: 'Others' },
      ]} />
      {category === 'other' && (
        <Input label="Additional explanation" required value={reason} maxLength={maxLength}
          onChange={(event) => onReason(event.target.value)} />
      )}
    </>
  );
}
