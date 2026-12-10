/** Auth endpoints (spec 5 "Auth"). */
import { useMutation, useQuery } from '@tanstack/react-query';
import type {
  ChallengeResponse,
  DemoInfo,
  Locale,
  LoginInput,
  OtpInput,
  Profile,
  RegisterInput,
  RegisterResponse,
  VerifyEmailResponse,
  VerifyOtpResponse,
} from '@paydesk/shared';
import { api, tokenStore } from './client';
import { queryClient, queryKeys } from './queryClient';

export function useMe(enabled: boolean) {
  return useQuery({
    queryKey: queryKeys.me,
    queryFn: ({ signal }) => api<Profile>('/me', { signal }),
    enabled,
    staleTime: 60_000,
  });
}

/** Shared demo accounts for the login page; `enabled: false` outside a demo server. */
export function useDemoInfo() {
  return useQuery({
    queryKey: queryKeys.demo,
    queryFn: ({ signal }) => api<DemoInfo>('/demo', { signal }),
    staleTime: Infinity,
    retry: false,
  });
}

export function useRegister() {
  return useMutation({
    mutationFn: (input: RegisterInput) =>
      api<RegisterResponse>('/auth/register', { method: 'POST', body: input }),
  });
}

export function useVerifyEmail() {
  return useMutation({
    mutationFn: (input: OtpInput) =>
      api<VerifyEmailResponse>('/auth/verify-email', { method: 'POST', body: input }),
  });
}

export function useLogin() {
  return useMutation({
    mutationFn: (input: LoginInput) =>
      api<ChallengeResponse>('/auth/login', { method: 'POST', body: input }),
  });
}

export function useVerifyOtp() {
  return useMutation({
    mutationFn: (input: OtpInput) =>
      api<VerifyOtpResponse>('/auth/verify-otp', { method: 'POST', body: input }),
  });
}

export function useResendOtp() {
  return useMutation({
    mutationFn: (challengeId: string) =>
      api<ChallengeResponse>('/auth/resend-otp', {
        method: 'POST',
        body: { challenge_id: challengeId },
      }),
  });
}

/** Revoke the token server-side; callers clear local state either way. */
export async function logout(): Promise<void> {
  if (!tokenStore.get()) return;
  await api<void>('/auth/logout', { method: 'POST' }).catch(() => undefined);
}

export function useUpdateLocale() {
  return useMutation({
    mutationFn: (locale: Locale) =>
      api<Profile>('/me/locale', { method: 'PATCH', body: { locale } }),
    onSuccess: (profile) => queryClient.setQueryData(queryKeys.me, profile),
  });
}
