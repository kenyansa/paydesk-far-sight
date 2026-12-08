/** Merchant onboarding and KYC endpoints (role:merchant). */
import { useMutation, useQuery } from '@tanstack/react-query';
import type {
  Merchant,
  Profile,
  KycDocType,
  KycDocumentResponse,
  MerchantProfileResponse,
  UpdateMerchantInput,
} from '@paydesk/shared';
import { api } from './client';
import { queryClient, queryKeys } from './queryClient';

function refreshMerchant() {
  void queryClient.invalidateQueries({ queryKey: queryKeys.merchant });
  void queryClient.invalidateQueries({ queryKey: queryKeys.me });
}

/**
 * Put the new merchant (and its status) into the session profile at once, so
 * the route guards never act on a stale status while /me refetches.
 */
function syncSession(merchant: Merchant) {
  queryClient.setQueryData<Profile>(queryKeys.me, (old) => (old ? { ...old, merchant } : old));
}

/** Profile + checklist. `refetchInterval` lets the under-review page notice a decision. */
export function useMerchantProfile(options: { refetchInterval?: number } = {}) {
  return useQuery({
    queryKey: queryKeys.merchant,
    queryFn: ({ signal }) => api<MerchantProfileResponse>('/merchant', { signal }),
    refetchInterval: options.refetchInterval,
  });
}

export function useUpdateMerchant() {
  return useMutation({
    mutationFn: (input: UpdateMerchantInput) =>
      api<MerchantProfileResponse>('/merchant', { method: 'PATCH', body: input }),
    onSuccess: (data) => {
      queryClient.setQueryData(queryKeys.merchant, data);
      syncSession(data.merchant);
    },
  });
}

export function useUploadDocument() {
  return useMutation({
    mutationFn: ({ docType, file }: { docType: KycDocType; file: File }) => {
      const form = new FormData();
      form.append('doc_type', docType);
      form.append('file', file);
      return api<KycDocumentResponse>('/merchant/kyc/documents', { method: 'POST', body: form });
    },
    onSuccess: refreshMerchant,
  });
}

export function useDeleteDocument() {
  return useMutation({
    mutationFn: (id: number) => api<void>(`/merchant/kyc/documents/${id}`, { method: 'DELETE' }),
    onSuccess: refreshMerchant,
  });
}

export function useSubmitKyc() {
  return useMutation({
    mutationFn: () => api<MerchantProfileResponse>('/merchant/kyc/submit', { method: 'POST' }),
    onSuccess: (data) => {
      queryClient.setQueryData(queryKeys.merchant, data);
      syncSession(data.merchant);
    },
  });
}
