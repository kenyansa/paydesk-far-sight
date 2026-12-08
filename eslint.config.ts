/**
 * Root ESLint flat config for all TypeScript workspaces (shared, web, mobile).
 * Workspaces may extend this with framework rules (React, React Native).
 * PHP in api/ is linted by Laravel Pint instead.
 */
import js from '@eslint/js';
import tseslint from 'typescript-eslint';
import prettier from 'eslint-config-prettier';
import reactHooks from 'eslint-plugin-react-hooks';
import reactRefresh from 'eslint-plugin-react-refresh';
import globals from 'globals';

export default tseslint.config(
  {
    ignores: [
      '**/node_modules/**',
      '**/dist/**',
      '**/build/**',
      '**/coverage/**',
      'api/**',
      'mobile/.expo/**',
      'mobile/expo-env.d.ts',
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
  // Web app (React + Vite).
  {
    files: ['web/src/**/*.{ts,tsx}'],
    languageOptions: { globals: { ...globals.browser } },
    plugins: { 'react-hooks': reactHooks, 'react-refresh': reactRefresh },
    rules: {
      ...reactHooks.configs.recommended.rules,
      'react-refresh/only-export-components': ['warn', { allowConstantExport: true }],
    },
  },
  {
    // shadcn/ui primitives export variants; the router module holds lazy pages; tests export helpers.
    files: [
      'web/src/components/ui/**',
      'web/src/router.tsx',
      'web/src/test/**',
      'web/src/**/*.test.{ts,tsx}',
    ],
    rules: { 'react-refresh/only-export-components': 'off' },
  },
  {
    files: ['web/src/**/*.test.{ts,tsx}', 'web/src/test/**'],
    languageOptions: { globals: { ...globals.jest, ...globals.node } },
  },
  // Mobile app (Expo / React Native).
  {
    files: ['mobile/src/**/*.{ts,tsx}'],
    plugins: { 'react-hooks': reactHooks },
    rules: { ...reactHooks.configs.recommended.rules },
  },
  {
    files: ['mobile/src/**/*.test.{ts,tsx}', 'mobile/jest.setup.ts'],
    languageOptions: { globals: { ...globals.jest, ...globals.node } },
  },
  // Turn off stylistic rules that Prettier handles.
  prettier,
);
