/** Payment endpoints (merchant and admin) and the dashboard summary. */
import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query';
import type {
  CreatePaymentInput,
  DashboardSummaryResponse,
  Paginated,
  Payment,
  PaymentFilters,
  PaymentResponse,
} from '@paydesk/shared';
import { api, downloadFile } from './client';
import { queryClient, queryKeys } from './queryClient';

/** How often an open payment is re-read while the UI waits for the payer (spec 3.2). */
export const PAYMENT_POLL_MS = 3_000;

export function useDashboard() {
  return useQuery({
    queryKey: queryKeys.dashboard,
    queryFn: ({ signal }) => api<DashboardSummaryResponse>('/dashboard/summary', { signal }),
    select: (r) => r.data,
  });
}

/** Merchant list, or every merchant's payments for admins. */
export function usePayments(filters: PaymentFilters, scope: 'merchant' | 'admin' = 'merchant') {
  return useQuery({
    queryKey: scope === 'admin' ? queryKeys.adminPayments(filters) : queryKeys.payments(filters),
    queryFn: ({ signal }) =>
      api<Paginated<Payment>>(scope === 'admin' ? '/admin/payments' : '/payments', {
        query: { ...filters },
        signal,
      }),
    placeholderData: keepPreviousData,
  });
}

/** One payment with its timeline. Polls every 3 s until it reaches a final status. */
export function usePayment(id: number | null, scope: 'merchant' | 'admin' = 'merchant') {
  return useQuery({
    queryKey: scope === 'admin' ? queryKeys.adminPayment(id ?? 0) : queryKeys.payment(id ?? 0),
    queryFn: ({ signal }) =>
      api<PaymentResponse>(`${scope === 'admin' ? '/admin/payments' : '/payments'}/${id}`, {
        signal,
      }),
    enabled: id !== null,
    select: (r) => r.data,
    refetchInterval: (query) =>
      query.state.data && !query.state.data.data.is_terminal ? PAYMENT_POLL_MS : false,
  });
}

/** After a payment changes, lists and KPIs are stale. */
export function invalidatePaymentLists(): void {
  void queryClient.invalidateQueries({ queryKey: ['payments'] });
  void queryClient.invalidateQueries({ queryKey: queryKeys.dashboard });
}

export function useCreatePayment() {
  return useMutation({
    mutationFn: ({
      input,
      idempotencyKey,
    }: {
      input: CreatePaymentInput;
      idempotencyKey: string;
    }) => api<PaymentResponse>('/payments', { method: 'POST', body: input, idempotencyKey }),
    onSuccess: (r) => {
      queryClient.setQueryData(queryKeys.payment(r.data.id), r);
      invalidatePaymentLists();
    },
  });
}

export function useRetryPayment() {
  return useMutation({
    mutationFn: ({ id, idempotencyKey }: { id: number; idempotencyKey: string }) =>
      api<PaymentResponse>(`/payments/${id}/retry`, { method: 'POST', idempotencyKey }),
    onSuccess: (r) => {
      queryClient.setQueryData(queryKeys.payment(r.data.id), r);
      invalidatePaymentLists();
    },
  });
}

/** Admin: success → reversed (ledger reversal, merchant emailed). */
export function useReversePayment() {
  return useMutation({
    mutationFn: ({ id, reason }: { id: number; reason: string }) =>
      api<PaymentResponse>(`/admin/payments/${id}/reverse`, { method: 'POST', body: { reason } }),
    onSuccess: (r) => {
      queryClient.setQueryData(queryKeys.adminPayment(r.data.id), r);
      void queryClient.invalidateQueries({ queryKey: ['admin', 'payments'] });
      void queryClient.invalidateQueries({ queryKey: ['ledger'] });
    },
  });
}

/** CSV of the current filters (no paging): merchant or admin list. */
export function useExportPayments(scope: 'merchant' | 'admin') {
  return useMutation({
    // Paging does not apply to an export (undefined values are left out of the URL).
    mutationFn: (filters: PaymentFilters) =>
      downloadFile(scope === 'admin' ? '/admin/payments/export' : '/payments/export', {
        ...filters,
        page: undefined,
        per_page: undefined,
      }),
  });
}
