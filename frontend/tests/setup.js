/** Exercises the setup behavior with Vitest and local fixtures or mocked dependencies. */

import '@testing-library/jest-dom/vitest';
import { afterEach, vi } from 'vitest';
import { cleanup } from '@testing-library/react';

afterEach(() => {
  cleanup();
  vi.clearAllMocks();
});

// jsdom does not implement matchMedia, which Tailwind-adjacent code and some
// component libraries probe for.
if (!window.matchMedia) {
  window.matchMedia = (query) => ({
    matches: false,
    media: query,
    onchange: null,
    /**
     * Handles add event listener for setup.
     */
    addEventListener: () => {},
    /**
     * Handles remove event listener for setup.
     */
    removeEventListener: () => {},
    /**
     * Handles add listener for setup.
     */
    addListener: () => {},
    /**
     * Handles remove listener for setup.
     */
    removeListener: () => {},
    /**
     * Handles dispatch event for setup.
     */
    dispatchEvent: () => false,
  });
}
