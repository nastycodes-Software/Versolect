import { describe, expect, it } from 'vitest';
import { href, parse } from './router';

describe('router', () => {
  it('keeps the view and its filters in the address', () => {
    expect(href('content', { missing: 'de', search: 'a&b', page: null, type: '' })).toBe('#/content?missing=de&search=a%26b');
    expect(parse('#/content?missing=de&search=a%26b')).toEqual({ path: ['content'], params: { missing: 'de', search: 'a&b' } });
    expect(parse('#/translate/post/5/pt-br')).toEqual({ path: ['translate', 'post', '5', 'pt-br'], params: {} });
    expect(parse('')).toEqual({ path: [], params: {} });
  });
});
