import { expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import AdminReviewListPage from '@/pages/admin/reviews/ReviewListPage';
import { reviewApi } from '@/services/api/reviewApi';
import { renderWithProviders } from './utils';

vi.mock('@/services/api/reviewApi', () => ({ reviewApi: { adminList: vi.fn() } }));

it('shows visibility and restoration actions without any archive controls', async () => {
  reviewApi.adminList.mockResolvedValue({
    items: [
      { id: 1, rating: 5, is_visible: true },
      { id: 2, rating: 4, is_visible: false },
      { id: 3, rating: 3, deleted_at: '2026-12-09' },
    ],
  });
  renderWithProviders(<AdminReviewListPage />);

  expect(await screen.findByRole('button', { name: 'Hide review 1' })).toBeInTheDocument();
  expect(screen.getByRole('button', { name: 'Show review 2' })).toBeInTheDocument();
  expect(screen.getByRole('button', { name: 'Restore review 3 as hidden' })).toBeInTheDocument();
  expect(screen.queryByRole('button', { name: /archive review|archive selected/i })).not.toBeInTheDocument();
  expect(screen.queryByRole('checkbox', { name: /select review/i })).not.toBeInTheDocument();
});
