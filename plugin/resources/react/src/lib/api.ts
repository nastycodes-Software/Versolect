import { config } from '@/lib/config';

export interface Language {
  id: number;
  code: string;
  locale: string;
  englishName: string;
  nativeName: string;
  isDefault: boolean;
  isEnabled: boolean;
  isRtl: boolean;
  flag: string | null;
  icon: string | null;
  fallbackCode: string | null;
  region: string | null;
  order: number;
  /** Whether WordPress itself is translated. */
  hasPack: boolean;
  /** As in PHP, for example "j. F Y". Empty: like the site. */
  dateFormat: string;
  timeFormat: string;
}

export interface DateFormat {
  format: string;
  /** The current date or time. */
  preview: string;
}

/** A language that can be added with one click. */
export type CatalogLanguage = Pick<
  Language,
  'code' | 'locale' | 'englishName' | 'nativeName' | 'flag' | 'isRtl' | 'hasPack'
>;

export interface Catalog {
  /** Of the site. */
  locale: string;
  canInstall: boolean;
  languages: CatalogLanguage[];
}

export interface Setup {
  locales: string[];
  urlMode: Settings['urlMode'];
  postTypes: string[];
}

export type SyncField =
  | 'taxonomies'
  | 'meta'
  | 'thumbnail'
  | 'template'
  | 'format'
  | 'sticky'
  | 'author'
  | 'date'
  | 'parent'
  | 'order'
  | 'comments';

export interface Settings {
  urlMode: 'prefix' | 'subdomain' | 'domain' | 'query';
  hideDefaultPrefix: boolean;
  detectBrowserLanguage: boolean;
  copyContent: boolean;
  sync: SyncField[];
  domainMap: Record<string, string>;
  enabledPostTypes: string[];
  enabledTaxonomies: string[];
  /** First part of addresses per type and language: { 'post:product': { de: 'produkt' } } */
  slugs: Record<string, Record<string, string>>;
  aiTranslation: boolean;
  /** Empty: WordPress decides. */
  aiProvider: string;
}

/** The connection to language models, which belongs to WordPress. */
export interface AiState {
  isEnabled: boolean;
  /** Unsupported: WordPress is too old. Disabled: the site or its host forbids it. */
  state: 'unsupported' | 'disabled' | 'unconnected' | 'ready';
  providers: { id: string; name: string; isConnected: boolean }[];
  connectorsUrl: string;
}

export interface Term {
  /** In the default language. */
  term: string;
  /** None at all: the term stays as it is in every language. */
  translations: Record<string, string>;
  note: string;
}

export interface Guidance {
  tone: string;
  tones: Record<string, string>;
  glossary: Term[];
}

export type ProblemId =
  | 'same-slug'
  | 'language-address'
  | 'domains'
  | 'unknown-language'
  | 'different-language'
  | 'front-page'
  | 'hreflang'
  | 'originals'
  | 'orphans';

export interface Problem {
  id: ProblemId;
  count: number;
  isSerious: boolean;
  isRepairable: boolean;
  /** The first ones. */
  items: {
    objectType: 'post' | 'term' | 'group' | 'language';
    objectId: number;
    title: string;
    detail: string;
    lang: string;
    editUrl: string;
  }[];
}

export interface ContentType {
  slug: string;
  label: string;
  /** First part of its addresses, if they have one. */
  base: string | null;
  /** Address of its archive, if that is another one. */
  archiveBase: string | null;
  /** A plugin or theme states that it has languages, so this cannot be turned off. */
  isRequired: boolean;
}

export interface Integration {
  name: string;
  /** Null while the plugin is not active. */
  version: string | null;
  /** Oldest version that works. */
  requires: string;
  isActive: boolean;
}

export interface TranslatableString {
  key: string;
  context: string;
  name: string;
  value: string;
  isMultiline: boolean;
  /** By language code. Outdated: the original has changed since. */
  translations: Record<string, { value: string; isOutdated: boolean }>;
}

export type StringStatus = 'missing' | 'outdated' | 'translated';

export interface StringFilter {
  lang: string;
  search?: string;
  status?: StringStatus;
  page: number;
}

export interface StringList {
  items: TranslatableString[];
  total: number;
  contexts: string[];
}

export const STRINGS_PER_PAGE = 50;

export interface TranslationCoverage {
  code: string;
  name: string;
  translated: number;
  /** Not finished, so not translated yet. */
  drafts: number;
  /** Translations that are older than the last change of their original. */
  outdated: number;
  total: number;
  percent: number;
}

export type ObjectType = 'post' | 'term';

export interface TypeCoverage {
  objectType: ObjectType;
  subtype: string;
  label: string;
  total: number;
  translated: Record<string, number>;
  drafts: Record<string, number>;
  outdated: Record<string, number>;
}

export interface TranslationStatistics {
  groups: number;
  objects: number;
  coverage: TranslationCoverage[];
  types: TypeCoverage[];
}

export interface ContentItem {
  objectId: number;
  subtype: string;
  title: string;
  status: string;
  language: string;
  translations: Record<string, number>;
  /** Languages whose translation is not finished. */
  drafts: string[];
  /** Languages whose translation is older than the last change. */
  outdated: string[];
  editUrl: string;
}

export interface ContentFilter {
  objectType: ObjectType;
  subtype?: string;
  missing?: string;
  drafts?: string;
  outdated?: string;
  search?: string;
  page: number;
}

export const CONTENT_PER_PAGE = 25;

export type UnitState = 'initial' | 'review' | 'translated';

export interface Unit {
  id: string;
  field: string;
  /** Text with tags as `<g id="1">…</g>` and `<x id="2"/>`. */
  source: string;
  target: string | null;
  state: UnitState;
  codes: { id: number; name: string }[];
}

export interface Texts {
  objectType: ObjectType;
  objectId: number;
  title: string;
  sourceLang: string;
  targetLang: string;
  targetId: number | null;
  status: string;
  canPublish: boolean;
  isMirror: boolean;
  sourceEditUrl: string;
  targetEditUrl: string;
  targetUrl: string;
  units: Unit[];
}

export interface SaveTexts {
  objectType: ObjectType;
  objectId: number;
  lang: string;
  texts: Record<string, string>;
  status?: 'draft' | 'pending' | 'publish';
}

export interface BulkTranslateResult {
  objectId: number;
  targetLang: string;
  newId?: number;
  error?: string;
}

export interface ExchangeItem {
  type: 'post' | 'term' | 'media' | 'strings';
  id: number;
}

export interface XliffExport {
  targetLangs: string[];
  version: '1.2' | '2.1';
  onlyMissing: boolean;
  items?: ExchangeItem[];
  postTypes?: string[];
  taxonomies?: string[];
  media?: boolean;
  strings?: boolean;
}

export interface XliffFile {
  name: string;
  content: string;
  items: number;
  units: number;
  /** Words without a translation. */
  words: number;
}

export interface XliffImport {
  content: string;
  dryRun: boolean;
  status?: 'draft' | 'pending' | 'publish';
}

export interface XliffResult extends ExchangeItem {
  title: string;
  result: 'created' | 'updated' | 'unchanged' | 'failed';
  texts: number;
  /** Texts of the file that no longer fit. */
  outdated: number;
  message: string;
  editUrl: string;
}

/** Work in the background. */
export interface Jobs {
  pending: number;
  running: number;
  failed: number;
  errors: { id: number; type: string; payload: Record<string, unknown>; error: string; failedAt: string }[];
}

export interface ExportPayload {
  version: string;
  exportedAt: string;
  settings?: Settings;
  guidance?: Guidance;
  languages?: Language[];
}

async function request<T>(path: string, init: RequestInit = {}): Promise<T> {
  const { apiUrl, nonce } = config();

  const headers = new Headers(init.headers);
  headers.set('Content-Type', 'application/json');
  if (nonce) {
    headers.set('X-WP-Nonce', nonce);
  }

  // Without pretty permalinks the route itself is a query parameter.
  const url = apiUrl + (apiUrl.includes('?') ? path.replace('?', '&') : path);
  // Answers in the language of the user, not of the site.
  const response = await fetch(`${url}${url.includes('?') ? '&' : '?'}_locale=user`, {
    ...init,
    headers,
    credentials: 'same-origin',
  });

  if (!response.ok) {
    const body = await response.json().catch(() => ({}));
    throw new Error(body?.message ?? `Request failed with status ${response.status}`);
  }

  const payload = (await response.json()) as { data?: T } | T;
  return (payload as { data?: T }).data ?? (payload as T);
}

export const api = {
  listLanguages: () => request<Language[]>('/languages'),
  getLanguage: (code: string) => request<Language>(`/languages/${code}`),
  createLanguage: (data: Partial<Language>) =>
    request<Language>('/languages', { method: 'POST', body: JSON.stringify(data) }),
  updateLanguage: (code: string, data: Partial<Language>) =>
    request<Language>(`/languages/${code}`, { method: 'PATCH', body: JSON.stringify(data) }),
  deleteLanguage: (code: string) =>
    request<{ deleted: boolean }>(`/languages/${code}`, { method: 'DELETE' }),
  setDefault: (code: string) =>
    request<Language>('/languages/default', { method: 'POST', body: JSON.stringify({ code }) }),
  reorder: (order: Record<string, number>) =>
    request<{ reordered: boolean }>('/languages/reorder', {
      method: 'POST',
      body: JSON.stringify({ order }),
    }),
  getSettings: () => request<Settings>('/settings'),
  updateSettings: (data: Partial<Settings>) =>
    request<Settings>('/settings', { method: 'PATCH', body: JSON.stringify(data) }),
  translationStatistics: () => request<TranslationStatistics>('/content/statistics'),
  catalog: () => request<Catalog>('/catalog'),
  setup: (data: Setup) => request<{ languages: string[] }>('/setup', { method: 'POST', body: JSON.stringify(data) }),
  installPack: (code: string) => request<{ hasPack: boolean }>(`/languages/${code}/pack`, { method: 'POST' }),
  content: ({ objectType, page, ...filter }: ContentFilter) => {
    const params = new URLSearchParams({
      objectType,
      originals: 'true',
      page: String(page),
      per_page: String(CONTENT_PER_PAGE),
    });
    Object.entries(filter).forEach(([name, value]) => value && params.set(name, value));
    return request<{ total: number; items: ContentItem[] }>(`/content?${params}`);
  },
  bulkTranslate: (objectType: ObjectType, objectIds: number[], targetLangs: string[]) =>
    request<BulkTranslateResult[]>('/content/bulk-translate', {
      method: 'POST',
      body: JSON.stringify({ objectType, objectIds, targetLangs }),
    }),
  queueTranslate: (objectType: ObjectType, objectIds: number[], targetLangs: string[]) =>
    request<{ queued: number }>('/content/bulk-translate', {
      method: 'POST',
      body: JSON.stringify({ objectType, objectIds, targetLangs, background: true }),
    }),
  texts: (objectType: ObjectType, objectId: number, lang: string) =>
    request<Texts>(`/content/texts?${new URLSearchParams({ objectType, objectId: String(objectId), lang })}`),
  saveTexts: (data: SaveTexts) =>
    request<Texts & { texts: number; outdated: number }>('/content/texts', { method: 'POST', body: JSON.stringify(data) }),
  resync: (objectType: string, objectId: number) =>
    request<{ synced: number }>('/content/resync', {
      method: 'POST',
      body: JSON.stringify({ objectType, objectId }),
    }),
  resyncAll: () => request<{ queued: number }>('/content/resync-all', { method: 'POST' }),
  jobs: () => request<Jobs>('/jobs'),
  exportXliff: (options: XliffExport) =>
    request<{ files: XliffFile[] }>('/exchange/export', { method: 'POST', body: JSON.stringify(options) }),
  importXliff: (options: XliffImport) =>
    request<{ sourceLang: string; targetLang: string; queued: number; results: XliffResult[] }>('/exchange/import', {
      method: 'POST',
      body: JSON.stringify(options),
    }),
  retryJob: (id: number) =>
    request<{ retried: number }>('/jobs/retry', { method: 'POST', body: JSON.stringify({ id }) }),
  discardJob: (id: number) =>
    request<{ deleted: number }>('/jobs/failed', { method: 'DELETE', body: JSON.stringify({ id }) }),
  postTypes: () => request<ContentType[]>('/post-types'),
  taxonomies: () => request<ContentType[]>('/taxonomies'),
  integrations: () => request<Integration[]>('/integrations'),
  ai: () => request<AiState>('/ai'),
  guidance: () => request<Guidance>('/ai/guidance'),
  updateGuidance: (data: Partial<Guidance>) =>
    request<Guidance>('/ai/guidance', { method: 'PATCH', body: JSON.stringify(data) }),
  suggestTexts: (objectType: ObjectType, objectId: number, lang: string, units: string[], signal?: AbortSignal) =>
    request<{ texts: Record<string, string>; failed: string[]; incomplete: string[] }>('/ai/texts', {
      method: 'POST',
      body: JSON.stringify({ objectType, objectId, lang, units }),
      signal,
    }),
  suggestString: (key: string, lang: string) =>
    request<{ value: string }>(`/ai/strings/${key}`, { method: 'POST', body: JSON.stringify({ lang }) }),
  draftWithAi: (objectIds: number[], targetLangs: string[]) =>
    request<{ queued: number }>('/ai/drafts', { method: 'POST', body: JSON.stringify({ objectIds, targetLangs }) }),
  health: () => request<Problem[]>('/health'),
  repair: (id: ProblemId) =>
    request<{ repaired: number; problems: Problem[] }>('/health/repair', { method: 'POST', body: JSON.stringify({ id }) }),
  dateFormats: (code: string, date: string, time: string) =>
    request<Record<'dateFormat' | 'timeFormat', DateFormat[]>>(`/languages/${code}/formats?${new URLSearchParams({ date, time })}`),
  strings: (filter: StringFilter) => {
    const params = new URLSearchParams({ lang: filter.lang, page: String(filter.page), per_page: String(STRINGS_PER_PAGE) });
    if (filter.search) params.set('search', filter.search);
    if (filter.status) params.set('status', filter.status);
    return request<StringList>(`/strings?${params}`);
  },
  saveString: (key: string, lang: string, value: string) =>
    request<TranslatableString>(`/strings/${key}`, { method: 'POST', body: JSON.stringify({ lang, value }) }),

  /** Languages and settings of the site, to use them on another one. */
  exportData: async (): Promise<ExportPayload> => ({
    version: '1.0.0',
    exportedAt: new Date().toISOString(),
    settings: await api.getSettings(),
    guidance: await api.guidance(),
    languages: await api.listLanguages(),
  }),

  /** Returns what went wrong. */
  importData: async (payload: ExportPayload): Promise<string[]> => {
    const errors: string[] = [];
    const attempt = async (name: string, action: () => Promise<unknown>) => {
      try {
        await action();
      } catch (error) {
        errors.push(`${name}: ${error instanceof Error ? error.message : String(error)}`);
      }
    };

    const known = new Set((await api.listLanguages()).map(({ code }) => code));

    // Languages first: settings refer to them. One of them has to be the
    // default language at any time, so that comes after all exist.
    for (const { id: _id, hasPack: _hasPack, isDefault: _isDefault, fallbackCode: _fallback, ...language } of payload.languages ?? []) {
      const { code, ...changes } = language;
      await attempt(language.nativeName, () =>
        known.has(code) ? api.updateLanguage(code, changes) : api.createLanguage(language)
      );
    }
    for (const { code, nativeName, isDefault, fallbackCode } of payload.languages ?? []) {
      if (isDefault) {
        await attempt(nativeName, () => api.setDefault(code));
      }
      if (fallbackCode) {
        await attempt(nativeName, () => api.updateLanguage(code, { fallbackCode }));
      }
    }
    if (payload.settings) {
      const { settings } = payload;
      await attempt('Settings', () => api.updateSettings(settings));
    }
    if (payload.guidance) {
      const { guidance } = payload;
      await attempt('Glossary', () => api.updateGuidance(guidance));
    }

    return errors;
  },
};
