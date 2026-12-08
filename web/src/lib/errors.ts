import { ApiError } from '@/api/client';

/** Human message for any error a query or mutation throws. */
export function errorMessage(error: unknown, t: (key: string) => string): string {
  if (error instanceof ApiError) {
    if (error.isNetworkError) return t('errors.network');
    if (error.status === 429) return t('errors.tooManyRequests');
    return error.message;
  }
  return t('errors.generic');
}
