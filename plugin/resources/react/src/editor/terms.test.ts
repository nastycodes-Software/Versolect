import { beforeEach, describe, expect, it } from 'vitest';
import { editor } from '@/test/wordpress';
import { postLanguage, withLanguage } from './terms';

describe('terms in the editor', () => {
  beforeEach(() => {
    window.versolectConfig = { postTypes: ['post'], defaultLanguage: 'en', termRoutes: ['/wp/v2/categories'] };
    Object.assign(editor, { type: 'post', language: 'de' });
  });

  it('have the language of the post', () => {
    expect(postLanguage()).toBe('de');
    expect(withLanguage({ path: '/wp/v2/categories?per_page=100' }, 'de').path).toBe('/wp/v2/categories?per_page=100&lang=de');
    expect(withLanguage({ path: '/wp/v2/categories', method: 'POST', data: { name: 'Neu' } }, 'de').data).toEqual({
      name: 'Neu',
      versolect_language: 'de',
    });
  });

  it('stay as they are when certain terms are requested, or no language applies', () => {
    for (const path of ['/wp/v2/categories?include=1,2', '/wp/v2/categories?post=5', '/wp/v2/categories?lang=en', '/wp/v2/users']) {
      expect(withLanguage({ path }, 'de').path).toBe(path);
    }
    editor.type = 'wp_template';
    expect(postLanguage()).toBeNull();
    expect(withLanguage({ path: '/wp/v2/categories' }, null).path).toBe('/wp/v2/categories');
  });
});
