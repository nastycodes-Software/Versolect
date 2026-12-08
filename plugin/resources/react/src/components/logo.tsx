/**
 * Two equal speech bubbles, one of them turned around: an original and its
 * translation. The files are in docs/logo.
 */
export function Logo({ className }: { className?: string }) {
  return (
    <svg viewBox="6 6 52 52" className={className} aria-hidden="true">
      <path fill="currentColor" d="M6 40V23A17 17 0 1 1 23 40Z" />
      <path className="fill-brand" d="M43.48 24H58V41A17 17 0 0 1 24.18 43.47A20.5 20.5 0 0 0 43.48 24Z" />
    </svg>
  );
}
