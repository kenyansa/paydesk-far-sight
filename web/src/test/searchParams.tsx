/**
 * In-memory stand-in for react-router's useSearchParams, for Jest.
 * react-router 8 ships ESM that uses import.meta, which Jest's CommonJS
 * runtime cannot load, so tests of URL-driven pages mock the module:
 *
 *   jest.mock('react-router', () => jest.requireActual('@/test/searchParams').routerMock);
 *   setInitialUrl('/transactions?status=pending');
 */
import { useCallback, useState } from 'react';

let initial = new URLSearchParams();

/** Query string the next rendered page starts with. */
export function setInitialUrl(url: string): void {
  initial = new URLSearchParams(url.split('?')[1] ?? '');
}

type Next = URLSearchParams | ((prev: URLSearchParams) => URLSearchParams);

function useSearchParams(): [URLSearchParams, (next: Next, options?: unknown) => void] {
  const [params, setParams] = useState(() => new URLSearchParams(initial));
  const set = useCallback(
    (next: Next) => setParams((prev) => (typeof next === 'function' ? next(prev) : next)),
    [],
  );
  return [params, set];
}

export const routerMock = { useSearchParams };
