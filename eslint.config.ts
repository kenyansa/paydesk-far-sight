/**
 * Root ESLint flat config for all TypeScript workspaces (shared, web, mobile).
 * Workspaces may extend this with framework rules (React, React Native).
 * PHP in api/ is linted by Laravel Pint instead.
 */
import js from '@eslint/js';
import tseslint from 'typescript-eslint';
import prettier from 'eslint-config-prettier';

export default tseslint.config(
  {
    ignores: [
      '**/node_modules/**',
      '**/dist/**',
      '**/build/**',
      '**/coverage/**',
      'api/**',
      'mobile/.expo/**',
    ],
  },
  js.configs.recommended,
  ...tseslint.configs.recommended,
  {
    rules: {
      // Project rule: TypeScript only. Plain JS files should not appear.
      '@typescript-eslint/no-explicit-any': 'error',
      '@typescript-eslint/no-unused-vars': ['error', { argsIgnorePattern: '^_' }],
    },
  },
  // Turn off stylistic rules that Prettier handles.
  prettier,
);
