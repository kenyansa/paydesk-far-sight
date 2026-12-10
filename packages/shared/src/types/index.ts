/**
 * TypeScript types that mirror the Laravel API's JSON responses.
 * Filled in alongside each API phase (auth, merchants, payments, ...).
 */

/** Error shape returned by every failing API call (see CLAUDE.md). */
export interface ApiError {
  message: string;
  code: string;
  errors?: Record<string, string[]>;
}

// --- Auth (Phase 2) ---

export type UserRole = 'merchant' | 'admin' | 'payer';
export type Locale = 'en' | 'sw';
export type MerchantType = 'private' | 'government';
export type MerchantStatus =
  'draft' | 'submitted' | 'under_review' | 'active' | 'rejected' | 'suspended';
export type OtpPurpose = 'login' | 'email_verify';

/** UserResource */
export interface User {
  id: number;
  name: string;
  email: string;
  phone: string;
  role: UserRole;
  locale: Locale;
  email_verified_at: string | null;
}

/** MerchantResource */
export interface Merchant {
  id: number;
  type: MerchantType;
  business_name: string;
  registration_no: string | null;
  kra_pin: string | null;
  entity_code: string | null;
  department: string | null;
  status: MerchantStatus;
  rejection_reason: string | null;
  shortcode: string;
}

/**
 * An OTP challenge. `purpose` tells the client which screen comes next:
 * `login` → POST /auth/verify-otp, `email_verify` → POST /auth/verify-email.
 */
export interface OtpChallenge {
  challenge_id: string;
  purpose: OtpPurpose;
  expires_at: string;
  /** Only for a shared demo account on a demo server (see DemoInfo): the code itself. */
  demo_code?: string;
}

/** GET /demo. password and accounts are present only when a demo server has `enabled: true`. */
export interface DemoInfo {
  enabled: boolean;
  /** Where the browser build of the payer app is served (e.g. `/pay/`), or null. Always present. */
  payer_app_url: string | null;
  /** Shared password of the demo accounts. */
  password?: string;
  accounts?: DemoAccount[];
}

export interface DemoAccount {
  email: string;
  role: UserRole;
  name: string;
}

/** GET /me, PATCH /me/locale. `merchant` is null for admins and payers. */
export interface Profile {
  user: User;
  merchant: Merchant | null;
}

/** POST /auth/register (201) */
export interface RegisterResponse extends Profile {
  challenge: OtpChallenge;
}

/** POST /auth/login, POST /auth/resend-otp */
export interface ChallengeResponse {
  challenge: OtpChallenge;
}

/** POST /auth/verify-otp */
export interface VerifyOtpResponse extends Profile {
  token: string;
  token_expires_at: string;
}

/** POST /auth/verify-email */
export interface VerifyEmailResponse {
  user: User;
}

/** Auth error codes the UI may branch on (besides the generic ones). */
export type AuthErrorCode =
  | 'invalid_credentials'
  | 'otp_invalid'
  | 'otp_expired'
  | 'otp_locked'
  | 'otp_invalid_challenge'
  | 'forbidden_role'
  | 'unauthenticated'
  | 'too_many_requests';

// --- Merchant onboarding and KYC (Phase 3) ---

export type KycDocType = 'business_cert' | 'kra_pin' | 'national_id' | 'auth_letter' | 'entity_id';
export type KycDocumentStatus = 'pending' | 'approved' | 'rejected';

/** KycDocumentResource. `url` is signed and expires at `url_expires_at` (refetch to renew). */
export interface KycDocument {
  id: number;
  doc_type: KycDocType;
  original_name: string;
  mime: string;
  size: number;
  status: KycDocumentStatus;
  verification_note: string | null;
  reject_reason: string | null;
  reviewed_at: string | null;
  uploaded_at: string | null;
  url: string;
  url_expires_at: string;
}

/** Onboarding checklist: one item per required document type. */
export interface KycChecklist {
  items: { doc_type: KycDocType; document: KycDocument | null }[];
  required_count: number;
  uploaded_count: number;
  approved_count: number;
  /** Documents and details can change (draft or rejected). */
  editable: boolean;
  /** Enables the "Submit for review" button. */
  can_submit: boolean;
}

/** GET/PATCH /merchant, POST /merchant/kyc/submit */
export interface MerchantProfileResponse {
  merchant: Merchant;
  checklist: KycChecklist;
}

/** GET /merchant/kyc/requirements */
export interface KycRequirementsResponse {
  merchant_type: MerchantType;
  documents: KycDocType[];
  accepted_mime_types: string[];
  max_upload_kb: number;
}

/** POST /merchant/kyc/documents (201), POST /admin/kyc/documents/{id}/decision */
export interface KycDocumentResponse {
  document: KycDocument;
}

/** GET /admin/merchants/{id} and the approve/reject/suspend responses */
export interface AdminMerchantDetail extends MerchantProfileResponse {
  owner: User;
  reviewed_at: string | null;
}

/** One row of GET /admin/kyc/queue */
export interface KycQueueItem extends Merchant {
  owner: { name: string; email: string };
  documents_count: number;
  submitted_at: string | null;
}

export interface PageMeta {
  current_page: number;
  per_page: number;
  total: number;
  last_page: number;
}

export interface Paginated<T> {
  data: T[];
  meta: PageMeta;
}

/** KYC error codes the UI may branch on. */
export type KycErrorCode =
  | 'merchant_not_editable'
  | 'merchant_not_under_review'
  | 'merchant_not_active'
  | 'kyc_incomplete'
  | 'kyc_documents_not_approved'
  | 'document_locked'
  | 'invalid_transition'
  | 'invalid_signature';

// --- Payments (Phase 4) ---

export type PaymentStatus =
  'initiated' | 'pending' | 'success' | 'failed' | 'cancelled' | 'timeout' | 'reversed';
export type PaymentEventSource = 'api' | 'callback' | 'sweeper' | 'admin';

/** One step of a payment's timeline. */
export interface PaymentEvent {
  id: number;
  from_status: PaymentStatus | null;
  to_status: PaymentStatus;
  source: PaymentEventSource;
  payload: Record<string, unknown> | null;
  created_at: string;
}

/** PaymentResource. `amount` is whole KES (integer). */
export interface Payment {
  id: number;
  merchant_id: number;
  /** Present on admin and payer endpoints. */
  merchant?: { id: number; business_name: string };
  reference: string;
  description: string | null;
  amount: number;
  payer_phone: string;
  channel: 'mpesa' | 'card';
  status: PaymentStatus;
  /** Stop polling once true. */
  is_terminal: boolean;
  checkout_request_id: string | null;
  mpesa_receipt: string | null;
  result_code: number | null;
  failure_reason: string | null;
  paid_at: string | null;
  /** When the STK prompt expires (countdown in the UI). */
  expires_at: string | null;
  created_at: string;
  updated_at: string;
  /** Present on detail endpoints. */
  events?: PaymentEvent[];
}

/** POST /payments, POST /payments/{id}/retry, POST /pay (202), GET /payments/{id}, GET /pay/{id} */
export interface PaymentResponse {
  data: Payment;
}

/** GET /payments, /admin/payments, /pay/history filters */
export interface PaymentFilters {
  status?: PaymentStatus;
  from?: string; // YYYY-MM-DD
  to?: string; // YYYY-MM-DD
  q?: string;
  merchant_id?: number; // admin only
  page?: number;
  per_page?: number;
}

/** GET /public/merchants */
export interface PublicMerchant {
  id: number;
  business_name: string;
  type: MerchantType;
}

/** Payment error codes the UI may branch on. */
export type PaymentErrorCode =
  | 'merchant_not_active'
  | 'idempotency_key_required'
  | 'idempotency_key_invalid'
  | 'idempotency_conflict'
  | 'payment_not_retryable'
  | 'invalid_transition';

// --- Dashboard (GET /dashboard/summary) ---

export interface CollectedTotal {
  /** Whole KES. */
  amount: number;
  count: number;
}

export interface DashboardSummary {
  currency: 'KES';
  totals: { today: CollectedTotal; last_7_days: CollectedTotal; last_30_days: CollectedTotal };
  /** Percent of decided payments (last 30 days) that succeeded; null if none yet. */
  success_rate: number | null;
  /** Payments created in the last 30 days, per status. */
  status_counts: Record<PaymentStatus, number>;
  /** Payments still waiting (initiated or pending), any age. */
  open_count: number;
  /** Last 14 Nairobi days, oldest first, zero-filled. */
  daily: { date: string; amount: number; count: number }[];
  recent: Payment[];
}

export interface DashboardSummaryResponse {
  data: DashboardSummary;
}

// --- Ledger, reconciliation, audit log (Phase 6) ---

export type LedgerEntryType = 'credit' | 'reversal';

export interface LedgerEntry {
  id: number;
  type: LedgerEntryType;
  /** Signed whole KES: positive credit, negative reversal. */
  amount: number;
  balance_after: number;
  payment: { id: number; reference: string; mpesa_receipt: string | null; payer_phone: string };
  created_at: string;
}

export interface LedgerResponse extends Paginated<LedgerEntry> {
  summary: {
    currency: 'KES';
    balance: number;
    credits: CollectedTotal;
    reversals: CollectedTotal;
  };
}

export type MismatchType =
  | 'callback_success_payment_not_success'
  | 'payment_success_no_callback'
  | 'amount_mismatch'
  | 'duplicate_receipt'
  | 'stuck_pending';

export type ReconciliationRunStatus = 'running' | 'completed' | 'failed';

export interface ReconciliationRun {
  id: number;
  from_date: string;
  to_date: string;
  status: ReconciliationRunStatus;
  total_checked: number;
  total_mismatches: number;
  /** Payments checked that no mismatch points at. */
  matched: number;
  open_count: number;
  /** null for the nightly scheduled run. */
  run_by: { id: number; name: string } | null;
  created_at: string;
}

export interface ReconciliationItem {
  id: number;
  run_id: number;
  type: MismatchType;
  /** Type-specific facts: receipt, expected/actual, payment_status, settled_by, … */
  details: Record<string, unknown>;
  payment: {
    id: number;
    reference: string;
    amount: number;
    status: PaymentStatus;
    payer_phone: string;
    mpesa_receipt: string | null;
    merchant: { id: number; business_name: string } | null;
  } | null;
  callback_id: number | null;
  resolved_at: string | null;
  resolved_by: { id: number; name: string } | null;
  resolution_note: string | null;
  created_at: string;
}

export interface ReconciliationRunDetail extends ReconciliationRun {
  by_type: Partial<Record<MismatchType, number>>;
  items: ReconciliationItem[];
}

export type AuditEntityType =
  'user' | 'merchant' | 'kyc_document' | 'payment' | 'reconciliation_run' | 'reconciliation_item';

export interface AuditLogEntry {
  id: number;
  action: string;
  actor: { id: number; name: string; email: string; role: UserRole } | null;
  entity_type: AuditEntityType | string | null;
  entity_id: number | null;
  before: Record<string, unknown> | null;
  after: Record<string, unknown> | null;
  ip: string | null;
  user_agent: string | null;
  created_at: string;
}

export interface AuditLogResponse extends Paginated<AuditLogEntry> {
  /** Every action name recorded so far, for the filter. */
  actions: string[];
}

export interface AuditLogFilters {
  action?: string;
  actor_id?: number;
  entity_type?: AuditEntityType;
  entity_id?: number;
  from?: string;
  to?: string;
  page?: number;
  per_page?: number;
}
