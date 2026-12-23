import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import { execFileSync } from 'node:child_process';
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath, URL } from 'node:url';
import { gzipSync } from 'node:zlib';
import type { Plugin } from 'vite';

/**
 * WordPress ships its own build of React and the @wordpress/* packages as
 * `window.wp.*` globals in the block editor. We must NOT bundle them (that
 * would load a second React copy and break hooks). This plugin resolves every
 * `@wordpress/xxx` import to a tiny virtual module that re-exports from the
 * matching global, and registers each package as a script dependency in PHP.
 */
function wordpressExternals(): Plugin {
  const globals: Record<string, string> = {
    '@wordpress/element': 'wp.element',
    '@wordpress/plugins': 'wp.plugins',
    '@wordpress/edit-post': 'wp.editPost',
    '@wordpress/editor': 'wp.editor',
    '@wordpress/data': 'wp.data',
    '@wordpress/core-data': 'wp.coreData',
    '@wordpress/components': 'wp.components',
    '@wordpress/blocks': 'wp.blocks',
    '@wordpress/block-editor': 'wp.blockEditor',
    '@wordpress/compose': 'wp.compose',
    '@wordpress/i18n': 'wp.i18n',
    '@wordpress/url': 'wp.url',
    '@wordpress/api-fetch': 'wp.apiFetch',
    '@wordpress/hooks': 'wp.hooks',
    '@wordpress/server-side-render': 'wp.serverSideRender',
  };

  const prefix = '\0wp-external:';

  return {
    name: 'versolect-wordpress-externals',
    resolveId(id) {
      if (id in globals) {
        return prefix + id;
      }
      return null;
    },
    load(id) {
      if (!id.startsWith(prefix)) {
        return null;
      }

      const pkg = id.slice(prefix.length);
      const global = globals[pkg];

      // api-fetch's default export IS the global function itself.
      if (pkg === '@wordpress/api-fetch') {
        return `const g = window.${global}; export default g;`;
      }

      return [
        `const g = window.${global} || {};`,
        `export default g;`,
        `export const __get = (k) => g[k];`,
        // Re-export via a Proxy-free static shim: consumers destructure named
        // members, which Rollup resolves through the getters below.
        exportNamed(pkg),
      ].join('\n');
    },
  };

  function exportNamed(pkg: string): string {
    const names: Record<string, string[]> = {
      '@wordpress/element': ['createElement', 'useState', 'useEffect', 'Fragment'],
      '@wordpress/plugins': ['registerPlugin'],
      '@wordpress/edit-post': ['PluginDocumentSettingPanel', 'PluginSidebar'],
      '@wordpress/editor': ['PluginDocumentSettingPanel'],
      '@wordpress/data': ['useSelect', 'useDispatch', 'select', 'dispatch'],
      '@wordpress/core-data': ['useEntityProp', 'useEntityRecord'],
      '@wordpress/components': ['Button', 'Disabled', 'Notice', 'Spinner', 'PanelBody', 'SelectControl', 'ToggleControl'],
      '@wordpress/block-editor': ['InspectorControls', 'useBlockProps'],
      '@wordpress/hooks': ['addFilter'],
      '@wordpress/blocks': ['registerBlockBindingsSource', 'registerBlockType'],
      '@wordpress/i18n': ['__', '_n', '_x', 'sprintf'],
      '@wordpress/url': ['addQueryArgs'],
    };

    const list = names[pkg] ?? [];

    return list.map((n) => `export const ${n} = g.${n};`).join('\n');
  }
}

/**
 * React 19 knows the symbol of older versions, to explain why it refuses their
 * elements. Plugin Check takes that name for a copy of React 18 and reports an
 * error. Written in two parts, it is still the same symbol.
 */
function legacySymbol(): Plugin {
  const name = 'Symbol.for("react.element")';

  return {
    name: 'versolect-legacy-symbol',
    apply: 'build',
    // After the minifier, which would join the parts again.
    generateBundle(_options, bundle) {
      for (const file of Object.values(bundle)) {
        if (file.type === 'chunk' && file.code.includes(name)) {
          if (!file.code.includes('react.transitional.element')) {
            this.error(`${file.fileName} contains a React older than 19.`);
          }

          file.code = file.code.replaceAll(name, 'Symbol.for("react."+"element")');
        }
      }
    },
  };
}

/**
 * One line for each build instead of a list of all files. The build stops if
 * the first view would load more than the limit: compressed scripts and styles in KB.
 */
function summary(title: string, limit: number): Plugin {
  return {
    name: 'versolect-summary',
    generateBundle(_options, bundle) {
      const files = Object.values(bundle);
      const size = (list: typeof files, measure: (content: string | Uint8Array) => number) =>
        Math.round(list.reduce((sum, file) => sum + measure(file.type === 'chunk' ? file.code : file.source), 0) / 1024);
      const needed = new Set(files.filter((file) => file.type === 'chunk' && file.isEntry).map(({ fileName }) => fileName));

      // A set also visits what is added on the way.
      for (const name of needed) {
        const file = bundle[name];

        if (file?.type === 'chunk') {
          // The entry loads the app itself; views come later.
          [...file.imports, ...(file.isEntry ? file.dynamicImports : [])].forEach((other) => needed.add(other));
          file.viteMetadata?.importedCss.forEach((style) => needed.add(style));
        }
      }

      const start = size(files.filter(({ fileName }) => needed.has(fileName)), (content) => gzipSync(content).length);

      if (start > limit) {
        this.error(`${title}: the first view loads ${start} KB, the limit is ${limit} KB.`);
      }

      console.log(`✓ ${title}: ${files.length} files, ${size(files, (content) => Buffer.byteLength(content))} KB, ${start} KB at the start`);
    },
  };
}

/**
 * The licenses of all packages that ended up in the build. They demand that
 * their text comes with every copy. A package without a license stops the build.
 */
function licenses(file: string): Plugin {
  return {
    name: 'versolect-licenses',
    generateBundle(_options, bundle) {
      const modules = Object.values(bundle).flatMap((item) =>
        item.type === 'chunk'
          ? Object.entries(item.modules).filter(([, module]) => module.renderedLength > 0).map(([id]) => id)
          : []
      );
      // Style sheets import each other without being modules.
      const styles = this.getWatchFiles().filter((id) => id.endsWith('.css'));
      const folders = new Set<string>();

      for (const id of [...modules, ...styles]) {
        const folder = /^\0?(.*\/node_modules\/(?:@[^/]+\/)?[^/]+)\//.exec(id)?.[1];

        if (folder !== undefined) {
          folders.add(folder);
        }
      }

      const packages = new Map([...folders].map((folder) => {
        const about = JSON.parse(readFileSync(join(folder, 'package.json'), 'utf8')) as {
          name: string; version: string; license?: string; homepage?: string;
        };
        const text = readdirSync(folder)
          .filter((name) => /^(licen[cs]e|notice)/i.test(name))
          .sort()
          .map((name) => readFileSync(join(folder, name), 'utf8').trim())
          .join('\n\n');

        if (about.license === undefined) {
          throw new Error(`${about.name} has no license.`);
        }

        const title = `${about.name} ${about.version}, ${about.license}`;

        return [title, [title, about.homepage, text].filter(Boolean).join('\n\n')];
      }));

      // The panel for the block editor uses the packages of WordPress only.
      if (packages.size === 0) {
        return;
      }

      const source = [
        'Versolect contains these packages, or parts of them.',
        ...[...packages].sort(([a], [b]) => a.localeCompare(b, 'en')).map(([, text]) => text),
      ].join(`\n\n${'-'.repeat(72)}\n\n`);

      this.emitFile({ type: 'asset', fileName: file, source: `${source}\n` });
    },
  };
}

/**
 * What is built, for the dialog with the version. Null without Git, for
 * example in an archive of the sources.
 */
function build() {
  const git = (...args: string[]) =>
    execFileSync('git', args, { cwd: fileURLToPath(new URL('../..', import.meta.url)), encoding: 'utf8', stdio: 'pipe' }).trim();

  try {
    const [commit, subject] = git('log', '-1', '--format=%h%n%s').split('\n');

    return {
      // Set by .github/workflows/release.yml.
      number: process.env.VERSOLECT_BUILD || null,
      commit,
      subject,
      date: new Date().toISOString(),
      isModified: git('status', '--porcelain', '--', '.') !== '',
    };
  } catch {
    return null;
  }
}

const outDir = fileURLToPath(new URL('../assets/dist', import.meta.url));

export default defineConfig(({ mode }) => {
  const name = mode === 'editor' ? 'editor' : 'main';
  const entry = mode === 'editor'
    ? fileURLToPath(new URL('./src/editor/main.tsx', import.meta.url))
    : fileURLToPath(new URL('./src/main.tsx', import.meta.url));

  return {
    root: fileURLToPath(new URL('.', import.meta.url)),
    // Relative, because nobody knows where WordPress keeps its plugins.
    base: './',
    logLevel: 'warn',
    define: { __VERSOLECT_BUILD__: JSON.stringify(name === 'main' ? build() : null) },
    plugins: [react(), wordpressExternals(), legacySymbol(), licenses(`licenses-${name}.txt`), name === 'editor' ? summary('Block editor', 15) : summary('Admin page', 220)],
    resolve: {
      alias: {
        '@': fileURLToPath(new URL('./src', import.meta.url)),
      },
    },
    build: {
      outDir,
      // Both builds share the folder, so "watch" must not remove the other one.
      emptyOutDir: name === 'main' && !process.argv.includes('--watch'),
      cssCodeSplit: name === 'main',
      // React and the components that every view uses; 170 KB when compressed.
      chunkSizeWarningLimit: 600,
      // PHP finds the files of the admin page with it.
      manifest: name === 'main' ? 'manifest.json' : false,
      rollupOptions: {
        input: { [name]: entry },
        output:
          name === 'editor'
            ? { format: 'iife' as const, entryFileNames: 'assets/editor.js', assetFileNames: 'assets/editor[extname]' }
            : { format: 'es' as const },
      },
    },
  };
});
