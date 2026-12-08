/**
 * Payer endpoints (spec 5 "Mobile"): merchant search, POST /pay, status
 * polling and history. All are scoped server-side to the payer's own phone.
 */
import { useInfiniteQuery, useMutation, useQuery } from '@tanstack/react-query';
import type {
  Paginated,
  Payment,
  PaymentResponse,
  PayMerchantInput,
  PublicMerchant,
} from '@paydesk/shared';
import { api } from './client';
import { queryClient, queryKeys } from './queryClient';

/** How often an open payment is re-read while the payer approves it (same as web). */
export const PAYMENT_POLL_MS = 3_000;

export function useMerchantSearch(q: string) {
  return useQuery({
    queryKey: queryKeys.merchants(q),
    queryFn: ({ signal }) =>
      api<{ data: PublicMerchant[] }>('/public/merchants', { query: { q }, signal }),
    select: (r) => r.data,
    staleTime: 60_000,
  });
}

/** One payment. Polls every 3 s until it reaches a final status. */
export function usePayPayment(id: number) {
  return useQuery({
    queryKey: queryKeys.payment(id),
    queryFn: ({ signal }) => api<PaymentResponse>(`/pay/${id}`, { signal }),
    select: (r) => r.data,
    enabled: Number.isInteger(id) && id > 0,
    refetchInterval: (query) =>
      query.state.data && !query.state.data.data.is_terminal ? PAYMENT_POLL_MS : false,
  });
}

export function usePay() {
  return useMutation({
    mutationFn: ({ input, idempotencyKey }: { input: PayMerchantInput; idempotencyKey: string }) =>
      api<PaymentResponse>('/pay', { method: 'POST', body: input, idempotencyKey }),
    onSuccess: (r) => {
      queryClient.setQueryData(queryKeys.payment(r.data.id), r);
      void queryClient.invalidateQueries({ queryKey: queryKeys.history });
    },
  });
}

const HISTORY_PAGE_SIZE = 20;

export function usePayHistory() {
  return useInfiniteQuery({
    queryKey: queryKeys.history,
    queryFn: ({ pageParam, signal }) =>
      api<Paginated<Payment>>('/pay/history', {
        query: { page: pageParam, per_page: HISTORY_PAGE_SIZE },
        signal,
      }),
    initialPageParam: 1,
    getNextPageParam: (last) =>
      last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined,
  });
}
