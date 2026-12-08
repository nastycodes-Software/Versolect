import { describe, expect, it } from 'vitest';
import type { Unit } from '@/lib/api';
import { fromText, parts, toText } from './fragment';

const unit = (source: string, ids: number[]): Unit => ({
  id: 'content:1',
  field: 'content',
  source,
  target: null,
  state: 'initial',
  codes: ids.map((id) => ({ id, name: 'a' })),
});

describe('fragments', () => {
  const link = unit('Read <g id="1">more &amp; <g id="2">all</g></g><x id="3"/>', [1, 2, 3]);

  it('survive the way to the translator and back', () => {
    const text = toText(link, link.source);
    expect(text).toBe('Read <1>more & <2>all</2></1><3/>');
    expect(fromText(link, text)).toEqual({ fragment: link.source, isBroken: false, unused: [] });
    expect(parts(link, link.source).filter(({ isTag }) => isTag)).toHaveLength(5);
  });

  it('notice tags that are missing, not closed, crossed or used twice', () => {
    expect(fromText(link, '<1>x</1>')).toMatchObject({ isBroken: false, unused: [2, 3] });
    expect(fromText(link, '<1>x').isBroken).toBe(true);
    expect(fromText(link, '<1><2>x</1></2>').isBroken).toBe(true);
    expect(fromText(link, '<3/><3/>').isBroken).toBe(true);
  });

  it('treat everything else as text', () => {
    expect(fromText(link, '<b> & <9>').fragment).toBe('&lt;b&gt; &amp; &lt;9&gt;');

    // The text itself looks like a tag, so the tags look different.
    const odd = unit('&lt;1&gt; is <g id="1">one</g>', [1]);
    expect(toText(odd, odd.source)).toBe('<1> is ⟨1⟩one⟨/1⟩');
    expect(fromText(odd, toText(odd, odd.source)).fragment).toBe(odd.source);
  });
});
