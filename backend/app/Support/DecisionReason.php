<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Implements decision reason logic used by the Laravel application.
 */
class DecisionReason
{
    public const ACCOUNT = [
        'misconduct' => 'Misconduct',
        'misrepresentation' => 'Misrepresentation',
        'service_issue' => 'Service issue',
        'payment_issue' => 'Payment issue',
        'policy_breach' => 'Violation of platform policies',
        'other' => 'Others',
    ];

    public const VERIFICATION = [
        'unreadable' => 'Document is unreadable',
        'incomplete' => 'Document is incomplete',
        'expired' => 'Document has expired',
        'mismatch' => 'Document does not match the submitted information',
        'other' => 'Others',
    ];

    public const PAYMENT = [
        'amount_mismatch' => 'Amount does not match',
        'unreadable_proof' => 'Payment proof is unreadable',
        'unmatched_reference' => 'Payment reference could not be verified',
        'other' => 'Others',
    ];

    public const APPEAL = [
        'new_evidence' => 'New evidence supports the appeal',
        'decision_corrected' => 'Original decision corrected',
        'insufficient_evidence' => 'Insufficient evidence to overturn the decision',
        'decision_upheld' => 'Original decision upheld',
        'other' => 'Others',
    ];

    /**
     * Handles read for decision reason. It uses validated input. Receives $request, $options,
     * $field, $max, $min.
     */
    public static function read(Request $request, array $options, string $field = 'reason', int $max = 1000, int $min = 5): array
    {
        // Older clients send the existing free-text field directly.
        $data = $request->validate([
            'reason_category' => ['sometimes', 'required', Rule::in(array_keys($options))],
            $field => [$request->has('reason_category') && $request->input('reason_category') !== 'other' ? 'nullable' : 'required', 'string', 'min:'.$min, 'max:'.$max],
        ]);

        $category = $data['reason_category'] ?? null;
        if ($category === null || $category === 'other') {
            return ['reason_category' => 'other', $field => $data[$field]];
        }

        return ['reason_category' => $category, $field => $options[$category]];
    }
}
