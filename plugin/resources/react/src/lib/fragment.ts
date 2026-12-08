import type { Unit } from '@/lib/api';

/**
 * Texts contain tags as `<g id="1">…</g>` and `<x id="2"/>`. Translators see and
 * type them as `<1>…</1>` and `<2/>`.
 */
const TAG = /<g id="(\d+)">|<\/g>|<x id="(\d+)"\/>/g;

const unescape = (text: string) => text.replaceAll('&lt;', '<').replaceAll('&gt;', '>').replaceAll('&amp;', '&');
const escape = (text: string) => text.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');

/** Other brackets for a text that itself contains something like "<1>". */
const brackets = (unit: Unit): [string, string] =>
  /<\/?\d+\/?>/.test(unescape(unit.source.replace(TAG, ''))) ? ['⟨', '⟩'] : ['<', '>'];

export interface Part {
  text: string;
  isTag: boolean;
}

export function parts(unit: Unit, fragment: string): Part[] {
  const [open, close] = brackets(unit);
  const result: Part[] = [];
  const stack: string[] = [];
  let last = 0;

  for (const match of fragment.matchAll(TAG)) {
    const [tag, opened, single] = match;
    result.push({ text: unescape(fragment.slice(last, match.index)), isTag: false });
    last = match.index + tag.length;

    if (opened) {
      stack.push(opened);
      result.push({ text: `${open}${opened}${close}`, isTag: true });
    } else {
      result.push({ text: single ? `${open}${single}/${close}` : `${open}/${stack.pop() ?? ''}${close}`, isTag: true });
    }
  }

  result.push({ text: unescape(fragment.slice(last)), isTag: false });

  return result.filter(({ text }) => text !== '');
}

export const toText = (unit: Unit, fragment: string): string =>
  parts(unit, fragment)
    .map(({ text }) => text)
    .join('');

export interface Parsed {
  fragment: string;
  /** Tags that are not closed, closed too early or used twice. */
  isBroken: boolean;
  /** Ids of tags of the original that the text does not use. */
  unused: number[];
}

export function fromText(unit: Unit, text: string): Parsed {
  const [open, close] = brackets(unit);
  const known = new Set(unit.codes.map(({ id }) => id));
  const used = new Set<number>();
  const stack: number[] = [];
  let isBroken = false;
  let fragment = '';
  let last = 0;

  for (const match of text.matchAll(new RegExp(`${open}(/?)(\\d+)(/?)${close}`, 'g'))) {
    const [tag, closing, digits, single] = match;
    const id = Number(digits);

    if (!known.has(id)) {
      // Just text.
      continue;
    }

    fragment += escape(text.slice(last, match.index));
    last = match.index + tag.length;

    if (closing) {
      isBroken ||= stack.pop() !== id;
      fragment += '</g>';
      continue;
    }

    isBroken ||= used.has(id);
    used.add(id);

    if (single) {
      fragment += `<x id="${id}"/>`;
    } else {
      stack.push(id);
      fragment += `<g id="${id}">`;
    }
  }

  return {
    fragment: fragment + escape(text.slice(last)),
    isBroken: isBroken || stack.length > 0,
    unused: [...known].filter((id) => !used.has(id)),
  };
}
