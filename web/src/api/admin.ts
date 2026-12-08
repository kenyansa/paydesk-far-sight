/** Admin KYC review endpoints (role:admin). */
import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query';
import type {
  AdminMerchantDetail,
  KycDocumentResponse,
  KycQueueItem,
  Paginated,
} from '@paydesk/shared';
import { api } from './client';
import { queryClient, queryKeys } from './queryClient';

export interface QueueParams {
  status?: 'submitted' | 'under_review';
  page?: number;
  per_page?: number;
}

export function useKycQueue(params: QueueParams) {
  return useQuery({
    queryKey: queryKeys.kycQueue(params),
    queryFn: ({ signal }) =>
      api<Paginated<KycQueueItem>>('/admin/kyc/queue', { query: { ...params }, signal }),
    placeholderData: keepPreviousData,
  });
}

/**
 * Merchant detail with signed document URLs. Those expire after 5 minutes,
 * so the detail is re-read every 4 minutes to keep previews working.
 */
export function useAdminMerchant(id: number) {
  return useQuery({
    queryKey: queryKeys.adminMerchant(id),
    queryFn: ({ signal }) => api<AdminMerchantDetail>(`/admin/merchants/${id}`, { signal }),
    refetchInterval: 4 * 60_000,
  });
}

function refreshReview(merchantId: number) {
  void queryClient.invalidateQueries({ queryKey: queryKeys.adminMerchant(merchantId) });
  void queryClient.invalidateQueries({ queryKey: ['admin', 'kyc-queue'] });
}

export function useDocumentDecision(merchantId: number) {
  return useMutation({
    mutationFn: (input: {
      documentId: number;
      decision: 'approved' | 'rejected';
      reason?: string;
    }) =>
      api<KycDocumentResponse>(`/admin/kyc/documents/${input.documentId}/decision`, {
        method: 'POST',
        body: { decision: input.decision, reason: input.reason },
      }),
    onSuccess: () => refreshReview(merchantId),
  });
}

/** approve | reject | suspend: all return the updated merchant detail. */
export function useMerchantDecision(merchantId: number) {
  return useMutation({
    mutationFn: (input: { action: 'approve' | 'reject' | 'suspend'; reason?: string }) =>
      api<AdminMerchantDetail>(`/admin/merchants/${merchantId}/${input.action}`, {
        method: 'POST',
        body: input.reason ? { reason: input.reason } : {},
      }),
    onSuccess: (data) => {
      queryClient.setQueryData(queryKeys.adminMerchant(merchantId), data);
      refreshReview(merchantId);
    },
  });
}
