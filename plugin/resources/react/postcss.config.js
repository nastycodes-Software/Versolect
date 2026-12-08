import tailwindcss from '@tailwindcss/postcss';

// See AdminUiServiceProvider::render(). wp-admin has rules for elements, which
// lose against a class, and rules like `input[type="text"]:focus`, which only
// lose against an id.
const RESET = '.versolect-app';
const SCOPE = ':is(#versolect-root, #versolect-portal)';
const FIELD = /^(button|input|optgroup|select|textarea)\b/;
const ORDER = ['properties', 'theme', 'base', 'components', 'utilities'];

/**
 * Keeps the styles inside of the app, away from wp-admin, and the other way
 * round: rules in a cascade layer lose against any rule without one, and all
 * of wp-admin has none. So the layers are dissolved. Their order stays, the
 * scope makes every rule stronger than those of wp-admin, and that of the base
 * styles is weaker than that of the others.
 */
function scopeToApp() {
  const scope = (selector, isBase) => {
    const id = isBase && !FIELD.test(selector) ? RESET : SCOPE;
    if (/^(html|body|:root|:host)$/.test(selector)) return id;
    // The theme is a class of the app itself, not of the page.
    if (selector === '.dark') return `${id}.dark`;
    return `${id} ${selector}`;
  };
  const isInside = (node, test) => {
    for (let parent = node.parent; parent; parent = parent.parent) {
      if (test(parent)) return true;
    }
    return false;
  };

  return {
    postcssPlugin: 'versolect-scope',
    OnceExit(root, { result }) {
      if (!result.opts.from?.split('?')[0].endsWith('/src/index.css')) return;

      // All blocks of a layer move to its place: base styles, then utilities.
      const layers = [];
      root.walkAtRules('layer', (layer) => {
        if (layer.nodes) {
          layers.push(layer);
        } else {
          layer.remove();
        }
      });
      const start = layers[0];
      const rank = ({ params }) => ORDER.indexOf(params);
      const sorted = [...layers].sort((a, b) => rank(a) - rank(b)).flatMap(({ nodes, params }) =>
        nodes.map((node) => Object.assign(node.clone(), { isBase: params === 'base' }))
      );
      start?.before(sorted);
      layers.forEach((layer) => layer.remove());

      root.walkRules((rule) => {
        const isNested = isInside(rule, (parent) => parent.type === 'rule');
        const isFrame = isInside(rule, (parent) => parent.type === 'atrule' && parent.name.endsWith('keyframes'));

        if (isNested && rule.selector.startsWith(':where(')) {
          // Space between children. Alone it would lose against the base styles.
          rule.selector = `${SCOPE} ${rule.selector}`;
        } else if (!isNested && !isFrame) {
          rule.selectors = [...new Set(rule.selectors.map((selector) => scope(selector, rule.isBase)))];
        }
      });
    },
  };
}
scopeToApp.postcss = true;

/** @type {import('postcss-load-config').Config} */
export default {
  plugins: [tailwindcss(), scopeToApp()],
};
