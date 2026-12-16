import { createElement as el, Fragment } from '@wordpress/element';
import { registerPlugin } from '@wordpress/plugins';
import { TemplatePanel } from './template-panel';
import { TranslationPanel } from './translation-panel';
import { registerBindingSources } from './bindings';
import { registerSwitcherBlock } from './switcher-block';
import { limitTerms } from './terms';
import './editor.css';

limitTerms();
registerBindingSources();
registerSwitcherBlock();

registerPlugin('versolect', {
  render: () => el(Fragment, null, el(TranslationPanel, null), el(TemplatePanel, null)),
  icon: 'translation',
});
