import { __ as translate, _n as plural, sprintf } from '@wordpress/i18n';

const DOMAIN = 'versolect';

/** Numbers as the language of the admin writes them. */
export const formatNumber = (value: number): string => value.toLocaleString(document.documentElement.lang || undefined);

/** Translates a text and fills in its placeholders. */
export const __ = (text: string, ...values: (string | number)[]): string =>
  values.length === 0 ? translate(text, DOMAIN) : sprintf(translate(text, DOMAIN), ...values);

/** Like __(), with the count as its first placeholder: "%s text", "%s texts". */
export const _n = (one: string, many: string, count: number, ...values: (string | number)[]): string =>
  sprintf(plural(one, many, count, DOMAIN), formatNumber(count), ...values);
