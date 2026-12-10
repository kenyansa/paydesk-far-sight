/** One React Query client for the app, plus the query keys every hook shares. */
import { QueryClient } from '@tanstack/react-query';
import { ApiError } from './client';

export const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      staleTime: 15_000,
      // Retry flaky networks, but not answers the API gave on purpose (4xx).
      retry: (count, error) =>
        count < 2 && !(error instanceof ApiError && error.status >= 400 && error.status < 500),
    },
    mutations: { retry: false },
  },
});

export const queryKeys = {
  demo: ['demo'] as const,
  me: ['me'] as const,
  merchants: (q: string) => ['public-merchants', q] as const,
  history: ['pay-history'] as const,
  payment: (id: number) => ['pay', id] as const,
};
