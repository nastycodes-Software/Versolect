import type { Unit } from '@/lib/api';

/** What the server takes at once, and what a model answers in a reasonable time. */
const MAX_TEXTS = 20;
const MAX_LENGTH = 4000;

/** Small portions, so that the first suggestions appear soon. */
export function batches(units: Unit[]): Unit[][] {
  const result: Unit[][] = [];
  let length = 0;

  for (const unit of units) {
    const last = result[result.length - 1];

    if (!last || last.length >= MAX_TEXTS || length + unit.source.length > MAX_LENGTH) {
      result.push([unit]);
      length = unit.source.length;
    } else {
      last.push(unit);
      length += unit.source.length;
    }
  }

  return result;
}
