/** Admin reconciliation endpoints (spec 3.3). */
import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query';
import type {
  Paginated,
  ReconciliationItem,
  ReconciliationRun,
  ReconciliationRunDetail,
  ReconciliationRunInput,
} from '@paydesk/shared';
import { api } from './client';
import { queryClient, queryKeys } from './queryClient';

export type ItemFilter = 'open' | 'resolved' | undefined;

export function useReconciliationRuns(page: number) {
  return useQuery({
    queryKey: queryKeys.reconciliationRuns(page),
    queryFn: ({ signal }) =>
      api<Paginated<ReconciliationRun>>('/admin/reconciliation/runs', { query: { page }, signal }),
    placeholderData: keepPreviousData,
  });
}

export function useReconciliationRun(id: number, status: ItemFilter) {
  return useQuery({
    queryKey: queryKeys.reconciliationRun(id, status),
    queryFn: ({ signal }) =>
      api<{ data: ReconciliationRunDetail }>(`/admin/reconciliation/runs/${id}`, {
        query: { status },
        signal,
      }),
    select: (r) => r.data,
    placeholderData: keepPreviousData,
  });
}

/** Runs synchronously on the server; resolves with the finished run. */
export function useStartRun() {
  return useMutation({
    mutationFn: (input: ReconciliationRunInput) =>
      api<{ data: ReconciliationRunDetail }>('/admin/reconciliation/runs', {
        method: 'POST',
        body: input,
      }),
    onSuccess: () =>
      void queryClient.invalidateQueries({ queryKey: ['admin', 'reconciliation', 'runs'] }),
  });
}

export function useResolveItem() {
  return useMutation({
    mutationFn: ({ id, note }: { id: number; note: string }) =>
      api<{ data: ReconciliationItem }>(`/admin/reconciliation/items/${id}/resolve`, {
        method: 'POST',
        body: { note },
      }),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['admin', 'reconciliation'] }),
  });
}
