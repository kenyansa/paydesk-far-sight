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
