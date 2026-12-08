/**
 * Zod schemas for form and payload validation, shared by web and mobile.
 * They must match the Laravel request validation rules.
 */
import { z } from 'zod';

/** 2547XXXXXXXX (CLAUDE.md). Mirrors RegisterRequest::PHONE_REGEX. */
export const PHONE_REGEX = /^2547\d{8}$/;
/** Letter, 9 digits, letter. Mirrors RegisterRequest::KRA_PIN_REGEX (input is upper-cased). */
export const KRA_PIN_REGEX = /^[A-Z]\d{9}[A-Z]$/;

export const phoneSchema = z.string().trim().regex(PHONE_REGEX, 'Use the format 2547XXXXXXXX.');

/** Min 8 characters with at least one letter and one number (Password::min(8)->letters()->numbers()). */
export const passwordSchema = z
  .string()
  .min(8)
  .regex(/\p{L}/u, 'Include at least one letter.')
  .regex(/\d/, 'Include at least one number.');

const accountFields = {
  name: z.string().trim().min(1).max(255),
  email: z.string().trim().toLowerCase().email().max(255),
  phone: phoneSchema,
  password: passwordSchema,
  locale: z.enum(['en', 'sw']).optional(),
};

/** Step 1 of registration: the account fields every type shares. */
export const accountSchema = z.object(accountFields);
export type AccountInput = z.infer<typeof accountSchema>;

/** Step 2 of registration: business details for a private business. */
export const privateBusinessSchema = z.object({
  business_name: z.string().trim().min(1).max(255),
  registration_no: z.string().trim().min(1).max(50),
  kra_pin: z
    .string()
    .trim()
    .toUpperCase()
    .regex(KRA_PIN_REGEX, 'Use the KRA PIN format, e.g. P051234567X.'),
});

/** Step 2 of registration: entity details for a government entity. */
export const governmentEntitySchema = z.object({
  business_name: z.string().trim().min(1).max(255),
  entity_code: z.string().trim().min(1).max(50),
  department: z.string().trim().min(1).max(255),
});

/** POST /auth/register. The fields switch on `type` (RegisterRequest). */
export const registerSchema = z.discriminatedUnion('type', [
  z.object({
    type: z.literal('private'),
    ...accountFields,
    business_name: z.string().trim().min(1).max(255),
    registration_no: z.string().trim().min(1).max(50),
    kra_pin: z
      .string()
      .trim()
      .toUpperCase()
      .regex(KRA_PIN_REGEX, 'Use the KRA PIN format, e.g. P051234567X.'),
  }),
  z.object({
    type: z.literal('government'),
    ...accountFields,
    business_name: z.string().trim().min(1).max(255),
    entity_code: z.string().trim().min(1).max(50),
    department: z.string().trim().min(1).max(255),
  }),
  z.object({
    type: z.literal('payer'),
    ...accountFields,
  }),
]);
export type RegisterInput = z.infer<typeof registerSchema>;

/** POST /auth/login */
export const loginSchema = z.object({
  email: z.string().trim().toLowerCase().email(),
  password: z.string().min(1),
});
export type LoginInput = z.infer<typeof loginSchema>;

/** POST /auth/verify-otp and /auth/verify-email */
export const otpSchema = z.object({
  challenge_id: z.string().uuid(),
  code: z.string().regex(/^\d{6}$/, 'Enter the 6-digit code.'),
});
export type OtpInput = z.infer<typeof otpSchema>;

/** PATCH /me/locale */
export const localeSchema = z.object({ locale: z.enum(['en', 'sw']) });

// --- Merchant onboarding and KYC (Phase 3) ---

/** PATCH /merchant (partial). Send only the fields of the merchant's own type. */
export const updateMerchantSchema = z
  .object({
    business_name: z.string().trim().min(1).max(255),
    registration_no: z.string().trim().min(1).max(50),
    kra_pin: z
      .string()
      .trim()
      .toUpperCase()
      .regex(KRA_PIN_REGEX, 'Use the KRA PIN format, e.g. P051234567X.'),
    entity_code: z.string().trim().min(1).max(50),
    department: z.string().trim().min(1).max(255),
  })
  .partial();
export type UpdateMerchantInput = z.infer<typeof updateMerchantSchema>;

/** Client-side pre-check for a KYC upload; the server re-checks the content. */
export const KYC_MIME_TYPES = ['application/pdf', 'image/jpeg', 'image/png'] as const;
export const KYC_MAX_UPLOAD_KB = 5120;

/** POST /admin/kyc/documents/{id}/decision: a reason is required to reject. */
export const documentDecisionSchema = z
  .object({
    decision: z.enum(['approved', 'rejected']),
    reason: z.string().trim().max(1000).optional(),
  })
  .refine((v) => v.decision === 'approved' || (v.reason?.length ?? 0) > 0, {
    message: 'Give a reason for rejecting.',
    path: ['reason'],
  });

/** POST /admin/merchants/{id}/reject and /suspend */
export const reasonSchema = z.object({ reason: z.string().trim().min(1).max(1000) });

// --- Reconciliation (Phase 6) ---

/** Longest range one reconciliation run may cover (paydesk.reconciliation.max_range_days). */
export const MAX_RECONCILIATION_DAYS = 92;

const isoDate = z.string().regex(/^\d{4}-\d{2}-\d{2}$/, 'Pick a date.');

/** POST /admin/reconciliation/runs. The API also refuses future dates. */
export const reconciliationRunSchema = z
  .object({ from: isoDate, to: isoDate })
  .refine((v) => v.from <= v.to, {
    path: ['to'],
    message: 'The end date must be on or after the start date.',
  })
  .refine(
    (v) =>
      (Date.parse(`${v.to}T00:00:00Z`) - Date.parse(`${v.from}T00:00:00Z`)) / 86_400_000 + 1 <=
      MAX_RECONCILIATION_DAYS,
    { path: ['to'], message: `A run can cover at most ${MAX_RECONCILIATION_DAYS} days.` },
  );
export type ReconciliationRunInput = z.infer<typeof reconciliationRunSchema>;

/** POST /admin/reconciliation/items/{id}/resolve */
export const resolveItemSchema = z.object({
  note: z.string().trim().min(1, 'Add a note.').max(1000),
});

// --- Payments (Phase 4) ---

/** Daraja's STK Push ceiling (CreatePaymentRequest::MAX_AMOUNT). */
export const MAX_PAYMENT_AMOUNT = 250_000;

/** Whole KES only: no decimals, ever. */
export const amountSchema = z.coerce
  .number()
  .int('Whole shillings only.')
  .min(1)
  .max(MAX_PAYMENT_AMOUNT);

/** POST /payments (send with an Idempotency-Key header, e.g. crypto.randomUUID()). */
export const createPaymentSchema = z.object({
  amount: amountSchema,
  payer_phone: phoneSchema,
  reference: z.string().trim().min(1).max(64),
  description: z.string().trim().max(255).optional(),
});
export type CreatePaymentInput = z.infer<typeof createPaymentSchema>;

/** POST /pay (payer app; the phone comes from the account). */
export const payMerchantSchema = z.object({
  merchant_id: z.number().int().positive(),
  amount: amountSchema,
  reference: z.string().trim().max(64).optional(),
  description: z.string().trim().max(255).optional(),
});
export type PayMerchantInput = z.infer<typeof payMerchantSchema>;
