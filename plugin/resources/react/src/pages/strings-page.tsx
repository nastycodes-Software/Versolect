import { useDeferredValue, useRef, useState } from 'react';
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { FileSearchIcon, HistoryIcon, SparklesIcon, TypeIcon } from 'lucide-react';
import { toast } from 'sonner';
import { LanguageSelect } from '@/components/language-select';
import { Page } from '@/components/page';
import { Pager } from '@/components/pager';
import { SearchField } from '@/components/search-field';
import { Failure, Loading, Nothing } from '@/components/states';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useLanguages } from '@/hooks/queries';
import { api, STRINGS_PER_PAGE, type Language, type StringStatus, type TranslatableString } from '@/lib/api';
import { config } from '@/lib/config';
import { __ } from '@/lib/i18n';

const statuses = (): { value: StringStatus | 'all'; label: string }[] => [
  { value: 'all', label: __('All texts') },
  { value: 'missing', label: __('Not translated') },
  { value: 'outdated', label: __('Original changed') },
  { value: 'translated', label: __('Translated') },
];

/** Texts outside of posts and terms: site title, widgets, options of themes and plugins. */
export default function StringsPage() {
  const { data: languages = [] } = useLanguages();
  const [chosen, setChosen] = useState<string | null>(null);
  const [status, setStatus] = useState<StringStatus | 'all'>('all');
  const [query, setQuery] = useState('');
  const [page, setPage] = useState(1);
  const search = useDeferredValue(query.trim());

  const language: Language | undefined =
    languages.find(({ code }) => code === chosen) ?? languages.find(({ isDefault }) => !isDefault) ?? languages[0];
  const { data, error, refetch } = useQuery({
    queryKey: ['strings', language?.code, search, status, page],
    queryFn: () =>
      api.strings({ lang: language?.code ?? '', search, status: status === 'all' ? undefined : status, page }),
    enabled: !!language,
    placeholderData: keepPreviousData,
  });
  const isFiltered = search !== '' || status !== 'all';

  /** Every change of the filter starts at the first page again. */
  const filter = (change: () => void) => {
    change();
    setPage(1);
  };

  return (
    <Page
      title={__('Site texts')}
      description={__('What visitors see but is not in any page: the site title, widgets, and texts from the settings of themes and plugins.')}
    >
      <div className="flex flex-wrap gap-2">
        <SearchField label={__('Search texts')} value={query} onChange={(value) => filter(() => setQuery(value))} />
        <Select value={status} onValueChange={(value: StringStatus | 'all') => filter(() => setStatus(value))}>
          <SelectTrigger className="min-w-40" aria-label={__('Status')}>
            <SelectValue />
          </SelectTrigger>
          <SelectContent position="popper">
            {statuses().map(({ value, label }) => (
              <SelectItem key={value} value={value}>
                {label}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        {language && (
          <LanguageSelect languages={languages} value={language.code} onChange={(code) => filter(() => setChosen(code))} />
        )}
      </div>

      {error ? (
        <Failure error={error} onRetry={() => void refetch()} />
      ) : !data || !language ? (
        <Loading />
      ) : data.items.length === 0 ? (
        <Nothing
          icon={isFiltered ? FileSearchIcon : TypeIcon}
          title={isFiltered ? __('No text matches.') : __('This site has no such texts.')}
        />
      ) : (
        <ul className="divide-y overflow-hidden rounded-xl border">
          {data.items.map((item) => (
            <StringRow key={`${item.key}:${language.code}`} item={item} language={language} />
          ))}
        </ul>
      )}
      <Pager page={page} pages={Math.ceil((data?.total ?? 0) / STRINGS_PER_PAGE)} onChange={setPage} />
    </Page>
  );
}

/** Technical names help only with texts of plugins. */
function origin({ context, name }: TranslatableString): string {
  if (context === 'WordPress') {
    return { blogname: __('Site title'), blogdescription: __('Tagline') }[name] ?? name;
  }

  return context === 'Widgets' ? `${__('Widget')} · ${name.replace(/\.[0-9a-f]{12}$/, '').replace(/\.content$/, '')}` : `${context} · ${name}`;
}

function StringRow({ item, language }: { item: TranslatableString; language: Language }) {
  const client = useQueryClient();
  const stored = item.translations[language.code];
  const [text, setText] = useState(stored?.value ?? '');
  const save = useMutation({
    mutationFn: () => api.saveString(item.key, language.code, text),
    onSuccess: (saved) => {
      // WordPress may have cleaned the text.
      setText(saved.translations[language.code]?.value ?? '');
      toast.success(__('Translation saved.'));
      return client.invalidateQueries({ queryKey: ['strings'] });
    },
  });

  /** Leaving the field saves it, so it gets the focus to be read first. */
  const target = useRef<HTMLDivElement>(null);
  const suggest = useMutation({
    mutationFn: () => api.suggestString(item.key, language.code),
    onSuccess: ({ value }) => {
      setText(value);
      target.current?.querySelector<HTMLElement>('input, textarea')?.focus();
    },
  });
  // Strings are only written in the default language.
  const canSuggest = config().hasAi && !language.isDefault;

  const field = {
    value: text,
    lang: language.code,
    dir: language.isRtl ? 'rtl' : 'ltr',
    placeholder: item.value,
    'aria-label': origin(item),
    onChange: (event: { target: { value: string } }) => setText(event.target.value),
    onBlur: () => {
      if (text !== (stored?.value ?? '')) {
        save.mutate();
      }
    },
  };

  return (
    <li className="grid gap-3 p-4 md:grid-cols-2 md:gap-6">
      <div className="min-w-0 space-y-1">
        <p className="max-h-40 overflow-y-auto break-words whitespace-pre-wrap">{item.value}</p>
        <p className="flex flex-wrap items-center gap-2 text-xs break-all text-muted-foreground">
          {origin(item)}
          {stored?.isOutdated && (
            <span className="flex items-center gap-1 text-warning">
              <HistoryIcon className="size-3.5" /> {__('Original changed')}
            </span>
          )}
        </p>
      </div>
      <div ref={target} className="min-w-0 space-y-1.5">
        {item.isMultiline ? (
          <Textarea {...field} rows={2} />
        ) : (
          <Input
            {...field}
            onKeyDown={(event) => {
              if (event.key === 'Enter') {
                event.currentTarget.blur();
              }
            }}
          />
        )}
        {canSuggest && (
          <div className="flex items-center justify-between gap-2 text-xs text-muted-foreground">
            <span role="status">
              {suggest.data && suggest.data.value === text && text !== stored?.value
                ? __('Suggested by AI. It is saved when you leave the field.')
                : ''}
            </span>
            <Button size="xs" variant="ghost" disabled={suggest.isPending} onClick={() => suggest.mutate()}>
              {suggest.isPending ? <Spinner /> : <SparklesIcon />} {__('Suggest')}
            </Button>
          </div>
        )}
      </div>
    </li>
  );
}
