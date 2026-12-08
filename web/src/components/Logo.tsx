import { cn } from '@/lib/utils';

/** PayDesk wordmark: a green tile with a "P", then the name. */
export function Logo({ className, inverted = false }: { className?: string; inverted?: boolean }) {
  return (
    <span className={cn('inline-flex items-center gap-2 font-semibold', className)}>
      <span
        aria-hidden="true"
        className="flex size-7 items-center justify-center rounded-md bg-brand text-sm font-bold text-white"
      >
        P
      </span>
      <span className={inverted ? 'text-white' : 'text-navy'}>PayDesk</span>
    </span>
  );
}
