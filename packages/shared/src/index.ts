/**
 * Public entry point of @paydesk/shared.
 *
 * The web (Vite) and mobile (Expo) apps import everything through here, so
 * API contracts, validation rules and status labels stay identical on both.
 * Each folder is filled in as the matching backend phase lands (see plan.md).
 */
export * from './types';
export * from './schemas';
export * from './status';
export * from './validation';
