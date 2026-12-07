/** Collects feedback helpers so screens can reuse the same behavior. */

import Swal from 'sweetalert2';

/**
 * Handles show feedback for feedback. Receives icon, title, text.
 */
export function showFeedback(icon, title, text) {
  return Swal.fire({
    icon,
    title,
    text,
    timer: icon === 'success' ? 1800 : undefined,
    showConfirmButton: icon !== 'success',
  });
}
