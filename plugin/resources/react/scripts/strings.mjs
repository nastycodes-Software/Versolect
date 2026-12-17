/**
 * Finds the translatable texts of the interface. WP-CLI reads neither
 * TypeScript nor minified code, so bin/i18n.sh gives it the result.
 *
 *   node scripts/strings.mjs <file.pot> <map.json>
 */
import { readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join, relative } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import ts from 'typescript';

const root = fileURLToPath(new URL('..', import.meta.url));

/** The script that contains a file. */
const script = (file) => (file.startsWith('src/editor/') ? 'editor' : 'main');

/** @returns {{ text: string, plural: string | null, file: string, line: number, script: string }[]} */
export function findStrings() {
  const files = readdirSync(join(root, 'src'), { recursive: true })
    .map((name) => `src/${name.replaceAll('\\', '/')}`)
    .filter((name) => /\.tsx?$/.test(name) && !/\.(test|d)\.tsx?$/.test(name) && !name.startsWith('src/test/'))
    .sort();

  return files.flatMap((file) => {
    const found = [];
    const source = ts.createSourceFile(file, readFileSync(join(root, file), 'utf8'), ts.ScriptTarget.Latest, true);
    const visit = (node) => {
      if (ts.isCallExpression(node) && ts.isIdentifier(node.expression) && /^(__|_n)$/.test(node.expression.text)) {
        const texts = node.arguments.slice(0, node.expression.text === '_n' ? 2 : 1);
        const line = source.getLineAndCharacterOfPosition(node.getStart()).line + 1;

        if (!texts.every((text) => ts.isStringLiteralLike(text))) {
          throw new Error(`${file}:${line}: only literal texts can be translated.`);
        }

        found.push({ text: texts[0].text, plural: texts[1]?.text ?? null, file, line, script: script(file) });
      }
      ts.forEachChild(node, visit);
    };
    visit(source);

    return found;
  });
}

if (import.meta.url === pathToFileURL(process.argv[1] ?? '').href) {
  const [, , pot, map] = process.argv;
  const base = relative(join(root, '../..'), root).replaceAll('\\', '/');
  const strings = findStrings();
  const entries = new Map();

  for (const { text, plural, file, line } of strings) {
    const entry = entries.get(text) ?? { plural, places: [] };
    entry.plural ??= plural;
    entry.places.push(`${base}/${file}:${line}`);
    entries.set(text, entry);
  }

  const blocks = [...entries].map(([text, { plural, places }]) =>
    [
      ...places.map((place) => `#: ${place}`),
      `msgid ${JSON.stringify(text)}`,
      ...(plural === null ? ['msgstr ""'] : [`msgid_plural ${JSON.stringify(plural)}`, 'msgstr[0] ""', 'msgstr[1] ""']),
    ].join('\n')
  );
  const header = 'msgid ""\nmsgstr ""\n"Content-Type: text/plain; charset=UTF-8\\n"\n"X-Domain: versolect\\n"';
  writeFileSync(pot, `${[header, ...blocks].join('\n\n')}\n`);
  writeFileSync(map, JSON.stringify(Object.fromEntries(strings.map(({ file, script: name }) => [`${base}/${file}`, `${name}.js`]))));
}
