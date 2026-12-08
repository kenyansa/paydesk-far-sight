/** GET /ledger (active merchants). */
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import type { LedgerResponse } from '@paydesk/shared';
import { api } from './client';
import { queryKeys } from './queryClient';

export function useLedger(page: number) {
  return useQuery({
    queryKey: queryKeys.ledger(page),
    queryFn: ({ signal }) =>
      api<LedgerResponse>('/ledger', { query: { page, per_page: 20 }, signal }),
    placeholderData: keepPreviousData,
  });
}
