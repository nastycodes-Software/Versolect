// @vitest-environment node
import { readdirSync, readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import postcss from 'postcss';
import { describe, expect, it } from 'vitest';
import config from '../postcss.config.js';
import { findStrings } from './strings.mjs';

const path = (name) => fileURLToPath(new URL(name, import.meta.url));

describe('styles', () => {
  it('stay inside of the app, without cascade layers', async () => {
    const { root } = await postcss(config.plugins).process(readFileSync(path('../src/index.css'), 'utf8'), { from: path('../src/index.css') });
    const outside = [];

    root.walkAtRules('layer', () => {
      outside.push('@layer');
    });
    root.walkRules((rule) => {
      const { parent } = rule;
      const isPartOfAnother = parent?.type === 'rule' || (parent?.type === 'atrule' && parent.name.endsWith('keyframes'));
      let above = parent?.parent;
      while (above && above.type !== 'root' && above.type !== 'rule') above = above.parent;

      if (!isPartOfAnother && above?.type !== 'rule') {
        outside.push(...rule.selectors.filter((selector) => !/^(\.versolect-app|:is\(#versolect-root, #versolect-portal\))/.test(selector)));
      }
    });

    expect(outside).toEqual([]);
  });

  it.each([':root', '.dark'])('show the borders of fields with a contrast of 3:1 in %s', (theme) => {
    const { root } = postcss.parse(readFileSync(path('../src/index.css'), 'utf8')).toResult();
    const colors = {};
    root.each((rule) => {
      if (rule.type === 'rule' && rule.selector === theme) rule.walkDecls((decl) => { colors[decl.prop] = decl.value; });
    });
    // For a gray, the luminance is the cube of its lightness in OKLCH.
    const luminance = (name) => Number(/^oklch\(([\d.]+) 0 0\)$/.exec(colors[name])[1]) ** 3;

    for (const surface of ['--background', '--card', '--popover', '--muted']) {
      const [light, dark] = [luminance('--field'), luminance(surface)].sort((a, b) => b - a);
      expect((light + 0.05) / (dark + 0.05), surface).toBeGreaterThanOrEqual(3);
    }
  });
});

describe('translations', () => {
  const folder = path('../../../languages/');
  const files = readdirSync(folder).filter((name) => name.endsWith('.json'));

  it.each(files)('%s is complete', (name) => {
    const { messages } = JSON.parse(readFileSync(folder + name, 'utf8')).locale_data;
    const script = name.endsWith('-versolect-editor.json') ? 'editor' : 'main';
    const missing = findStrings().filter((found) => found.script === script && !messages[found.text]?.[0]);

    expect(files.length).toBeGreaterThan(0);
    // Run bin/i18n.sh and translate what it lists.
    expect(missing.map(({ text }) => text)).toEqual([]);
  });
});
