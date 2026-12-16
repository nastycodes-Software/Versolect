import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vitest';
import { apiFetch, editor } from '@/test/wordpress';
import { original, TemplatePanel } from './template-panel';

const languages = ['en', 'de', 'fr'].map((code) => ({ code, nativeName: code.toUpperCase(), flag: null }));
const part = (slug: string) => ({
  id: `theme//${slug}`,
  slug,
  theme: 'theme',
  area: 'footer',
  title: { raw: 'Footer', rendered: 'Footer' },
  content: { raw: '<!-- wp:paragraph /-->' },
});

interface Options {
  path: string;
  data?: { slug: string };
}

describe('TemplatePanel', () => {
  let parts: ReturnType<typeof part>[];

  beforeEach(() => {
    window.versolectConfig = { postTypes: ['post'], defaultLanguage: 'en', adminUrl: '/wp-admin/' };
    Object.assign(editor, { id: 'theme//footer', type: 'wp_template_part', isDirty: false, hasFailed: false });
    editor.savePost.mockClear();
    parts = [part('footer'), part('footer-de')];
    apiFetch.mockReset().mockImplementation(async ({ path, data }: Options) => {
      if (path.includes('/languages')) return { data: languages };
      if (data) parts = [...parts, part(data.slug)];
      return parts;
    });
  });

  it('links versions and creates one from what is stored', async () => {
    editor.isDirty = true;
    render(<TemplatePanel />);
    expect(await screen.findByText('Edit')).toHaveAttribute(
      'href',
      '/wp-admin/site-editor.php?postType=wp_template_part&postId=theme%2F%2Ffooter-de&canvas=edit'
    );
    fireEvent.click(screen.getByText('Create version'));

    await waitFor(() => expect(screen.getAllByText('Edit')).toHaveLength(2));
    expect(editor.savePost).toHaveBeenCalledOnce();
    expect(apiFetch).toHaveBeenCalledWith({
      path: '/wp/v2/template-parts',
      method: 'POST',
      data: {
        slug: 'footer-fr',
        theme: 'theme',
        title: 'Footer (FR)',
        content: '<!-- wp:paragraph /-->',
        status: 'publish',
        area: 'footer',
      },
    });
  });

  it('knows the original of a version', async () => {
    editor.id = 'theme//footer-de';
    render(<TemplatePanel />);
    expect(await screen.findByText('Current')).toBeInTheDocument();
    expect(screen.getByText('Edit').getAttribute('href')).toContain('theme%2F%2Ffooter&');
    expect(original('footer-de', ['en', 'de'], ['footer'])).toBe('footer');
    expect(original('made-in-de', ['en', 'de'], ['made-in-de'])).toBe('made-in-de');
  });

  it('is not there for posts and for names that WordPress uses itself', async () => {
    Object.assign(editor, { id: 1, type: 'post' });
    const { container, unmount } = render(<TemplatePanel />);
    expect(container).toBeEmptyDOMElement();
    unmount();

    parts = [part('page')];
    Object.assign(editor, { id: 'theme//page', type: 'wp_template' });
    const view = render(<TemplatePanel />);
    await waitFor(() => expect(view.container).toBeEmptyDOMElement());
  });
});
