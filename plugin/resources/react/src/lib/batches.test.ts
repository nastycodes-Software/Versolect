import { describe, expect, it } from 'vitest';
import type { Unit } from '@/lib/api';
import { batches } from './batches';

const units = (count: number, length: number): Unit[] =>
  Array.from({ length: count }, (_, index) => ({
    id: String(index),
    field: 'content',
    source: 'x'.repeat(length),
    target: null,
    state: 'initial',
    codes: [],
  }));

describe('batches', () => {
  it('limits number and length, and loses nothing', () => {
    expect(batches(units(45, 10)).map((batch) => batch.length)).toEqual([20, 20, 5]);
    expect(batches(units(5, 1500)).map((batch) => batch.length)).toEqual([2, 2, 1]);
    expect(batches(units(2, 9000)).map((batch) => batch.length)).toEqual([1, 1]);
    expect(batches([])).toEqual([]);
    expect(batches(units(45, 300)).flat().map(({ id }) => id)).toEqual(units(45, 300).map(({ id }) => id));
  });
});
