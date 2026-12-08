/** What PHP passes to the scripts. */
export interface Config {
  apiUrl: string;
  nonce: string;
  adminUrl: string;
  canManage: boolean;
  /** Whether translation with AI is turned on. */
  hasAi: boolean;
  /** Whether there are texts outside of posts and terms. */
  hasStrings: boolean;
  /** Empty as long as there are no languages. */
  defaultLanguage: string;
  /** Post types that have languages. */
  postTypes: string[];
  /** REST routes of the terms that have languages, e.g. "/wp/v2/categories". */
  termRoutes: string[];
}

declare global {
  interface Window {
    versolectConfig?: Partial<Config>;
  }
}

const defaults: Config = {
  apiUrl: '/wp-json/versolect/v1',
  nonce: '',
  adminUrl: '/wp-admin/',
  canManage: false,
  hasAi: false,
  hasStrings: false,
  defaultLanguage: '',
  postTypes: [],
  termRoutes: [],
};

export const config = (): Config => ({ ...defaults, ...window.versolectConfig });

/** After a setting has changed, so that the page need not be loaded again. */
export const updateConfig = (changes: Partial<Config>) => {
  window.versolectConfig = { ...window.versolectConfig, ...changes };
};
