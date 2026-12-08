/** GET /admin/audit-logs. */
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import type { AuditLogFilters, AuditLogResponse } from '@paydesk/shared';
import { api } from './client';
import { queryKeys } from './queryClient';

export function useAuditLogs(filters: AuditLogFilters) {
  return useQuery({
    queryKey: queryKeys.auditLogs(filters),
    queryFn: ({ signal }) =>
      api<AuditLogResponse>('/admin/audit-logs', { query: { ...filters }, signal }),
    placeholderData: keepPreviousData,
  });
}
