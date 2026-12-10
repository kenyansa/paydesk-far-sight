import { QueryClient } from '@tanstack/react-query';
import { ApiError } from './client';

/**
 * Shared React Query client. 4xx answers are final (no retry); network
 * errors and 5xx get two more tries, for flaky low-bandwidth connections.
 */
export const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      staleTime: 15_000,
      retry: (failureCount, error) => {
        if (error instanceof ApiError && error.status >= 400 && error.status < 500) return false;
        return failureCount < 2;
      },
    },
    mutations: { retry: false },
  },
});

/** Query keys in one place, so invalidation is consistent. */
export const queryKeys = {
  me: ['me'] as const,
  demo: ['demo'] as const,
  merchant: ['merchant'] as const,
  dashboard: ['dashboard'] as const,
  payments: (filters?: object) => ['payments', filters ?? {}] as const,
  payment: (id: number) => ['payment', id] as const,
  kycQueue: (params?: object) => ['admin', 'kyc-queue', params ?? {}] as const,
  adminMerchant: (id: number) => ['admin', 'merchant', id] as const,
  adminPayments: (filters?: object) => ['admin', 'payments', filters ?? {}] as const,
  adminPayment: (id: number) => ['admin', 'payment', id] as const,
  ledger: (page: number) => ['ledger', page] as const,
  reconciliationRuns: (page: number) => ['admin', 'reconciliation', 'runs', page] as const,
  reconciliationRun: (id: number, status?: string) =>
    ['admin', 'reconciliation', 'run', id, status ?? 'all'] as const,
  auditLogs: (filters: object) => ['admin', 'audit-logs', filters] as const,
};
