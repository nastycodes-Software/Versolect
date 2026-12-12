import { useDeferredValue, useEffect, useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { CheckIcon, ChevronDownIcon, CopyIcon, FileSearchIcon, HistoryIcon, PencilLineIcon, PlusIcon, SparklesIcon } from 'lucide-react';
import { toast } from 'sonner';
import { LanguageName } from '@/components/language-name';
import { Page } from '@/components/page';
import { Pager } from '@/components/pager';
import { SearchField } from '@/components/search-field';
import { Failure, Loading, Nothing } from '@/components/states';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuSub,
  DropdownMenuSubContent,
  DropdownMenuSubTrigger,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { useContent, useLanguages, useStatistics } from '@/hooks/queries';
import { api, CONTENT_PER_PAGE, type ContentItem, type Language, type ObjectType, type TypeCoverage } from '@/lib/api';
import { config } from '@/lib/config';
import { __, _n } from '@/lib/i18n';
import { href, navigate, useRoute } from '@/lib/router';

const ALL = 'all';
const STATES = ['missing', 'drafts', 'outdated'] as const;
/** More new translations than this are created in the background. */
const DIRECT = 20;

const statusName = (status: string): string =>
  ({
    draft: __('Draft'),
    pending: __('Pending review'),
    future: __('Scheduled'),
    private: __('Private'),
  })[status] ?? '';

export default function ContentPage() {
  const { params } = useRoute();
  const { data: languages = [] } = useLanguages();
  const { data: statistics } = useStatistics();
  const [query, setQuery] = useState(params.search ?? '');
  const search = useDeferredValue(query.trim());

  const [objectType, subtype] = (params.type ?? 'post:').split(':') as [ObjectType, string];
  const page = Math.max(1, Number(params.page) || 1);
  const kind = STATES.find((name) => params[name]);
  const state = kind ? `${kind}:${params[kind]}` : ALL;
  const { data, error, refetch } = useContent(
    { objectType, subtype, missing: params.missing, drafts: params.drafts, outdated: params.outdated, search, page },
    true
  );

  /** Every change of the filter starts at the first page again. */
  const filter = (changes: Record<string, string | number | null>) =>
    navigate('content', { ...params, page: null, ...changes }, { replace: true });

  useEffect(() => {
    if (search !== (params.search ?? '')) {
      filter({ search });
    }
  }, [search]);

  const types = statistics?.types ?? [];
  const isFiltered = search !== '' || state !== ALL;

  return (
    <Page
      title={__('Content')}
      description={__('Every original with its translations. Choose a language to translate side by side.')}
      actions={<NewMenu types={types} languages={languages} />}
    >
      <div className="flex flex-wrap gap-2">
        <SearchField label={__('Search titles')} value={query} onChange={setQuery} />
        <Select
          value={subtype ? `${objectType}:${subtype}` : `${objectType}:`}
          onValueChange={(type) => filter({ type: type === 'post:' ? null : type })}
        >
          <SelectTrigger aria-label={__('Type')} className="min-w-40">
            <SelectValue />
          </SelectTrigger>
          <SelectContent position="popper">
            <SelectItem value="post:">{__('All posts and pages')}</SelectItem>
            {types.map(({ objectType: kind, subtype: name, label }) => (
              <SelectItem key={`${kind}:${name}`} value={`${kind}:${name}`}>
                {label}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        <Select
          value={state}
          onValueChange={(value) => {
            const [kind, code] = value.split(':');
            filter({ missing: null, drafts: null, outdated: null, ...(code ? { [kind]: code } : {}) });
          }}
        >
          <SelectTrigger aria-label={__('Status')} className="min-w-44">
            <SelectValue />
          </SelectTrigger>
          <SelectContent position="popper">
            <SelectItem value={ALL}>{__('Any status')}</SelectItem>
            {languages.map(({ code, nativeName }) => (
              <SelectItem key={code} value={`missing:${code}`}>
                {__('Not translated: %s', nativeName)}
              </SelectItem>
            ))}
            {objectType === 'post' &&
              languages
                .filter(({ isDefault }) => !isDefault)
                .flatMap(({ code, nativeName }) => [
                  <SelectItem key={`drafts:${code}`} value={`drafts:${code}`}>
                    {__('Draft: %s', nativeName)}
                  </SelectItem>,
                  <SelectItem key={`outdated:${code}`} value={`outdated:${code}`}>
                    {__('Original changed: %s', nativeName)}
                  </SelectItem>,
                ])}
          </SelectContent>
        </Select>
      </div>

      {error ? (
        <Failure error={error} onRetry={() => void refetch()} />
      ) : !data ? (
        <Loading rows={8} />
      ) : data.items.length === 0 ? (
        <Nothing
          icon={isFiltered ? FileSearchIcon : PlusIcon}
          title={isFiltered ? __('Nothing matches') : __('There is no content yet')}
          description={isFiltered ? __('Change the search or the filter.') : undefined}
        />
      ) : (
        <>
          <List
            key={`${objectType}:${subtype}:${state}:${search}:${page}`}
            items={data.items}
            languages={languages}
            objectType={objectType}
            types={types}
          />
          <Pager
            page={page}
            pages={Math.ceil(data.total / CONTENT_PER_PAGE)}
            onChange={(next) => navigate('content', { ...params, page: next })}
          />
        </>
      )}
    </Page>
  );
}

interface ListProps {
  items: ContentItem[];
  languages: Language[];
  objectType: ObjectType;
  types: TypeCoverage[];
}

function List({ items, languages, objectType, types }: ListProps) {
  const [chosen, setChosen] = useState<number[]>([]);
  const labels = Object.fromEntries(types.map(({ subtype, label }) => [subtype, label]));

  return (
    <div className="space-y-3">
      <div className="overflow-hidden rounded-xl border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead className="w-10 ps-3">
                <Checkbox
                  aria-label={__('Select all')}
                  checked={chosen.length === items.length ? true : chosen.length > 0 ? 'indeterminate' : false}
                  onCheckedChange={(isOn) => setChosen(isOn === true ? items.map(({ objectId }) => objectId) : [])}
                />
              </TableHead>
              <TableHead>
                {chosen.length > 0 ? (
                  <BulkMenu ids={chosen} items={items} languages={languages} objectType={objectType} onDone={() => setChosen([])} />
                ) : (
                  __('Title')
                )}
              </TableHead>
              {languages.map((language) => (
                <TableHead key={language.code} className="w-12 text-center">
                  <Tooltip>
                    <TooltipTrigger asChild>
                      <span className={language.flag ? 'cursor-default text-base leading-none' : 'cursor-default text-xs'}>
                        <span aria-hidden="true">{language.flag || language.code.toUpperCase()}</span>
                        <span className="sr-only">{language.nativeName}</span>
                      </span>
                    </TooltipTrigger>
                    <TooltipContent>{language.nativeName}</TooltipContent>
                  </Tooltip>
                </TableHead>
              ))}
            </TableRow>
          </TableHeader>
          <TableBody>
            {items.map((item) => (
              <TableRow key={item.objectId} data-state={chosen.includes(item.objectId) ? 'selected' : undefined}>
                <TableCell className="ps-3">
                  <Checkbox
                    aria-label={__('Select %s', item.title || `#${item.objectId}`)}
                    checked={chosen.includes(item.objectId)}
                    onCheckedChange={(isOn) =>
                      setChosen(isOn === true ? [...chosen, item.objectId] : chosen.filter((id) => id !== item.objectId))
                    }
                  />
                </TableCell>
                <TableCell className="max-w-0 min-w-56">
                  <div className="flex items-center gap-2">
                    <a href={item.editUrl || undefined} className="truncate font-medium underline-offset-4 hover:underline">
                      {item.title || `#${item.objectId}`}
                    </a>
                    {statusName(item.status) && <Badge variant="secondary">{statusName(item.status)}</Badge>}
                  </div>
                  <div className="text-xs text-muted-foreground">{labels[item.subtype] ?? item.subtype}</div>
                </TableCell>
                {languages.map((language) => (
                  <TableCell key={language.code} className="p-0 text-center">
                    <State item={item} language={language} objectType={objectType} />
                  </TableCell>
                ))}
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>
    </div>
  );
}

function State({ item, language, objectType }: { item: ContentItem; language: Language; objectType: ObjectType }) {
  const { code, nativeName } = language;

  if (item.language === code) {
    return <span className="text-xs text-muted-foreground">{__('Original')}</span>;
  }

  const isDraft = item.drafts.includes(code);
  const isOutdated = item.outdated.includes(code);
  const isTranslated = item.translations[code] !== undefined;
  const label = isDraft
    ? __('%s: draft', nativeName)
    : isOutdated
    ? __('%s: the original has changed since', nativeName)
    : isTranslated
      ? __('%s: translated', nativeName)
      : __('Translate into %s', nativeName);

  return (
    <Tooltip>
      <TooltipTrigger asChild>
        <Button asChild size="icon-sm" variant="ghost">
          <a href={href(`translate/${objectType}/${item.objectId}/${code}`)} aria-label={label}>
            {isDraft ? (
              <PencilLineIcon className="text-muted-foreground" />
            ) : isOutdated ? (
              <HistoryIcon className="text-warning" />
            ) : isTranslated ? (
              <CheckIcon className="text-success" />
            ) : (
              <PlusIcon className="text-muted-foreground" />
            )}
          </a>
        </Button>
      </TooltipTrigger>
      <TooltipContent>{label}</TooltipContent>
    </Tooltip>
  );
}

interface BulkMenuProps {
  ids: number[];
  items: ContentItem[];
  languages: Language[];
  objectType: ObjectType;
  onDone: () => void;
}

/** Creates copies of the originals to translate later, or somewhere else. */
function BulkMenu({ ids, items, languages, objectType, onDone }: BulkMenuProps) {
  const client = useQueryClient();
  const missing = (code: string) =>
    items.filter(({ objectId, language, translations }) => ids.includes(objectId) && language !== code && !translations[code]);

  const create = useMutation({
    mutationFn: async (codes: string[]) => {
      const targets = [...new Set(codes.flatMap((code) => missing(code).map(({ objectId }) => objectId)))];

      if (codes.flatMap(missing).length > DIRECT) {
        await api.queueTranslate(objectType, targets, codes);
        return __('The translations are being created in the background.');
      }

      // Not every combination is missing, so one language after another.
      let created = 0;
      for (const code of codes) {
        const results = await api.bulkTranslate(objectType, missing(code).map(({ objectId }) => objectId), [code]);
        const failed = results.find(({ error }) => error);
        if (failed?.error) {
          throw new Error(failed.error);
        }
        created += results.length;
      }
      return _n('%s draft created.', '%s drafts created.', created);
    },
    onSuccess: (message) => {
      toast.success(message);
      onDone();
    },
    onSettled: () =>
      Promise.all([client.invalidateQueries({ queryKey: ['content'] }), client.invalidateQueries({ queryKey: ['jobs'] })]),
  });

  const draft = useMutation({
    mutationFn: (codes: string[]) => api.draftWithAi(ids, codes),
    onSuccess: ({ queued }) => {
      toast.success(
        queued > 0
          ? _n('%s translation is being drafted in the background.', '%s translations are being drafted in the background.', queued)
          : __('Everything is already published.')
      );
      onDone();
    },
    onSettled: () => client.invalidateQueries({ queryKey: ['jobs'] }),
  });

  const targets = languages.filter(({ code }) => missing(code).length > 0);
  /** Also drafts that somebody has begun. Terms have no drafts. */
  const unfinished = (code: string) =>
    items.filter(
      ({ objectId, language, translations, drafts }) =>
        ids.includes(objectId) && language !== code && (!translations[code] || drafts.includes(code))
    );
  const draftable = config().hasAi && objectType === 'post' ? languages.filter(({ code }) => unfinished(code).length > 0) : [];

  return (
    <div className="flex items-center gap-2">
      <span className="text-foreground">{_n('%s selected', '%s selected', ids.length)}</span>
      <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <Button size="sm" variant="outline" disabled={create.isPending || targets.length === 0}>
            <CopyIcon /> {__('Create drafts')} <ChevronDownIcon />
          </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="start" className="min-w-56">
          <DropdownMenuLabel>{__('Copies of the original, to translate later')}</DropdownMenuLabel>
          {targets.map((language) => (
            <DropdownMenuItem key={language.code} onSelect={() => create.mutate([language.code])}>
              <LanguageName language={language} />
              <span className="ms-auto text-muted-foreground tabular-nums">{missing(language.code).length}</span>
            </DropdownMenuItem>
          ))}
          {targets.length > 1 && (
            <>
              <DropdownMenuSeparator />
              <DropdownMenuItem onSelect={() => create.mutate(targets.map(({ code }) => code))}>{__('All languages')}</DropdownMenuItem>
            </>
          )}
        </DropdownMenuContent>
      </DropdownMenu>
      {draftable.length > 0 && (
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <Button size="sm" variant="outline" disabled={draft.isPending}>
              <SparklesIcon /> {__('Draft with AI')} <ChevronDownIcon />
            </Button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="start" className="min-w-56">
            <DropdownMenuLabel>{__('Missing texts are translated and saved as a draft')}</DropdownMenuLabel>
            {draftable.map((language) => (
              <DropdownMenuItem key={language.code} onSelect={() => draft.mutate([language.code])}>
                <LanguageName language={language} />
                <span className="ms-auto text-muted-foreground tabular-nums">{unfinished(language.code).length}</span>
              </DropdownMenuItem>
            ))}
            {draftable.length > 1 && (
              <>
                <DropdownMenuSeparator />
                <DropdownMenuItem onSelect={() => draft.mutate(draftable.map(({ code }) => code))}>{__('All languages')}</DropdownMenuItem>
              </>
            )}
          </DropdownMenuContent>
        </DropdownMenu>
      )}
      <Button size="sm" variant="ghost" asChild>
        <a href={href('files', { export: `${objectType}:${ids.join(',')}` })}>{__('Export')}</a>
      </Button>
    </div>
  );
}

/** Opens the editor for a new post in a certain language. */
function NewMenu({ types, languages }: { types: TypeCoverage[]; languages: Language[] }) {
  // Navigation menus have no page to create them.
  const posts = types.filter(({ objectType, subtype }) => objectType === 'post' && subtype !== 'wp_navigation');

  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <Button disabled={posts.length === 0}>
          <PlusIcon /> {__('New')}
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end">
        {posts.map(({ subtype, label }) => (
          <DropdownMenuSub key={subtype}>
            <DropdownMenuSubTrigger>{label}</DropdownMenuSubTrigger>
            <DropdownMenuSubContent>
              {languages.map((language) => (
                <DropdownMenuItem key={language.code} asChild>
                  <a href={`${config().adminUrl}post-new.php?${new URLSearchParams({ post_type: subtype, versolect_lang: language.code })}`}>
                    <LanguageName language={language} />
                  </a>
                </DropdownMenuItem>
              ))}
            </DropdownMenuSubContent>
          </DropdownMenuSub>
        ))}
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
