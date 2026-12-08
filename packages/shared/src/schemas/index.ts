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
