import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import {
  ArrowLeftIcon,
  CheckIcon,
  ChevronDownIcon,
  CircleDashedIcon,
  CopyIcon,
  EllipsisVerticalIcon,
  ExternalLinkIcon,
  HistoryIcon,
  PencilIcon,
  SparklesIcon,
} from 'lucide-react';
import { toast } from 'sonner';
import { LanguageSelect } from '@/components/language-select';
import { Failure, Loading, Nothing } from '@/components/states';
import { SwitchField } from '@/components/switch-field';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { ButtonGroup } from '@/components/ui/button-group';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Kbd } from '@/components/ui/kbd';
import { Progress } from '@/components/ui/progress';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { useLanguages, useTexts } from '@/hooks/queries';
import { api, type Language, type ObjectType, type SaveTexts, type Texts, type Unit } from '@/lib/api';
import { batches } from '@/lib/batches';
import { config } from '@/lib/config';
import { fromText, parts, toText } from '@/lib/fragment';
import { __, _n, formatNumber } from '@/lib/i18n';
import { isMac } from '@/lib/platform';
import { navigate, useRoute } from '@/lib/router';

export default function TranslatePage() {
  const { path } = useRoute();
  const [, type, id, lang = ''] = path;
  const objectType: ObjectType = type === 'term' ? 'term' : 'post';
  const { data, error, refetch } = useTexts(objectType, Number(id), lang);
  const { data: languages = [] } = useLanguages();

  if (error || !data) {
    return (
      <div className="mx-auto w-full max-w-5xl p-8">
        {error ? <Failure error={error} onRetry={() => void refetch()} /> : <Loading rows={8} />}
      </div>
    );
  }

  return <Editor key={`${data.objectId}:${data.targetLang}`} data={data} languages={languages} />;
}

const fieldName = (field: string): string =>
  ({ title: __('Title'), content: __('Content'), excerpt: __('Excerpt'), description: __('Description') })[field] ?? field;

function Editor({ data, languages }: { data: Texts; languages: Language[] }) {
  const client = useQueryClient();
  const { objectType, objectId, targetLang, units } = data;
  /** Only what the user has changed, by unit. */
  const [edits, setEdits] = useState<Record<string, string>>({});
  /** Texts from the language model that nobody has touched since. */
  const [suggested, setSuggested] = useState<Record<string, string>>({});
  const [isFiltered, setIsFiltered] = useState(false);
  const running = useRef<AbortController | null>(null);
  const list = useRef<HTMLDivElement>(null);

  const stored = useMemo(
    () => Object.fromEntries(units.map((unit) => [unit.id, unit.target === null ? '' : toText(unit, unit.target)])),
    [units]
  );
  const value = (unit: Unit) => edits[unit.id] ?? stored[unit.id];
  const changed = units.filter((unit) => edits[unit.id] !== undefined && edits[unit.id] !== stored[unit.id]);
  const broken = changed.some((unit) => fromText(unit, value(unit)).isBroken);
  const done = units.filter((unit) => value(unit).trim() !== '').length;
  const isDirty = changed.length > 0;

  const save = useMutation({
    mutationFn: (status?: SaveTexts['status']) =>
      api.saveTexts({
        objectType,
        objectId,
        lang: targetLang,
        texts: Object.fromEntries(
          changed
            // An empty text keeps what is stored.
            .filter((unit) => value(unit).trim() !== '')
            .map((unit) => [unit.id, fromText(unit, value(unit)).fragment])
        ),
        status,
      }),
    onSuccess: ({ texts: _texts, outdated, ...saved }, status) => {
      if (outdated > 0) {
        toast.warning(
          _n(
            '%s text was not saved. The original has changed, or the translation is built differently.',
            '%s texts were not saved. The original has changed, or the translation is built differently.',
            outdated
          )
        );
      } else {
        toast.success(status === 'publish' ? __('Saved and published.') : __('Translation saved.'));
      }
      // Keep what was not saved, so that nobody has to type it again.
      const open = new Set(outdated > 0 ? saved.units.filter(({ target }) => target === null).map(({ id }) => id) : []);
      const keep = (texts: Record<string, string>) => Object.fromEntries(Object.entries(texts).filter(([id]) => open.has(id)));
      setEdits(keep);
      setSuggested(keep);
      client.setQueryData(['content', 'texts', objectType, objectId, targetLang], saved);
      return client.invalidateQueries({ predicate: ({ queryKey }) => queryKey[0] === 'content' && queryKey[1] !== 'texts' });
    },
  });
  const canSave = isDirty && !broken && !save.isPending;

  const suggest = useMutation({
    mutationFn: async (chosen: Unit[]) => {
      const controller = new AbortController();
      running.current = controller;
      let failed = 0;
      let incomplete = 0;

      for (const batch of batches(chosen)) {
        const ids = batch.map(({ id }) => id);
        const result = await api.suggestTexts(objectType, objectId, targetLang, ids, controller.signal).catch((error: unknown) => {
          if (controller.signal.aborted) {
            return null;
          }
          throw error;
        });

        if (!result) {
          break;
        }

        const texts = Object.fromEntries(
          batch.flatMap((unit) => (result.texts[unit.id] === undefined ? [] : [[unit.id, toText(unit, result.texts[unit.id])]]))
        );
        failed += result.failed.length;
        incomplete += result.incomplete.length;
        setSuggested((current) => ({ ...current, ...texts }));
        // What somebody has typed in the meantime wins, unless they asked for this text.
        setEdits((current) => (chosen.length === 1 ? { ...current, ...texts } : { ...texts, ...current }));
      }

      return { failed, incomplete };
    },
    onSuccess: ({ failed, incomplete }) => {
      if (failed > 0) {
        toast.warning(_n('%s text has no usable suggestion.', '%s texts have no usable suggestion.', failed));
      }
      if (incomplete > 0) {
        toast.warning(
          _n(
            '%s suggestion lacks a link or formatting. Select the words and insert it with the button below the text.',
            '%s suggestions lack a link or formatting. Select the words and insert it with the button below the text.',
            incomplete
          )
        );
      }
    },
  });
  const empty = units.filter((unit) => value(unit).trim() === '');

  useEffect(() => () => running.current?.abort(), []);

  const saveRef = useRef(() => {});
  saveRef.current = () => {
    if (canSave) {
      save.mutate(undefined);
    }
  };

  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if (event.key.toLowerCase() === 's' && (event.metaKey || event.ctrlKey)) {
        event.preventDefault();
        saveRef.current();
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, []);

  useEffect(() => {
    if (!isDirty) {
      return;
    }
    const warn = (event: BeforeUnloadEvent) => event.preventDefault();
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  }, [isDirty]);

  // Somebody may have translated in WordPress, in another tab.
  const mayReload = !isDirty && !save.isPending && !suggest.isPending;
  useEffect(() => {
    if (!mayReload) {
      return;
    }
    const reload = () => {
      if (document.visibilityState === 'visible') {
        void client.invalidateQueries({ queryKey: ['content', 'texts', objectType, objectId, targetLang] });
      }
    };
    document.addEventListener('visibilitychange', reload);
    return () => document.removeEventListener('visibilitychange', reload);
  }, [mayReload, client, objectType, objectId, targetLang]);

  /** Links inside of the app do not leave the page, so ask here. */
  const mayLeave = () => !isDirty || window.confirm(__('Discard the changes that are not saved?'));

  const next = useCallback(() => {
    const fields = [...(list.current?.querySelectorAll('textarea') ?? [])];
    const start = fields.indexOf(document.activeElement as HTMLTextAreaElement) + 1;
    (fields.slice(start).find((field) => field.value.trim() === '') ?? fields[start])?.focus();
  }, []);

  const sourceLanguage = languages.find(({ code }) => code === data.sourceLang);
  const targetLanguage = languages.find(({ code }) => code === targetLang);
  const shown = isFiltered ? units.filter((unit) => unit.state !== 'translated' || edits[unit.id] !== undefined) : units;

  return (
    <div className="flex min-h-full flex-col">
      <header className="sticky top-0 z-10 border-b bg-background/90 backdrop-blur">
        <div className="mx-auto flex w-full max-w-6xl flex-wrap items-center gap-3 px-4 py-3 md:px-8">
          <Button
            size="icon"
            variant="ghost"
            aria-label={__('Back to the content')}
            onClick={() => mayLeave() && navigate('content', objectType === 'term' ? { type: 'term:' } : {})}
          >
            <ArrowLeftIcon className="rtl:rotate-180" />
          </Button>
          <div className="min-w-56 flex-1">
            <h1 className="truncate font-semibold tracking-tight">{data.title || `#${objectId}`}</h1>
            <div className="flex items-center gap-2 text-xs text-muted-foreground">
              <Progress value={units.length > 0 ? (done / units.length) * 100 : 0} className="w-24" aria-label={__('Progress')} />
              <span className="tabular-nums">{__('%1$s of %2$s', formatNumber(done), formatNumber(units.length))}</span>
              {data.status === 'publish' && <Badge variant="secondary">{__('Published')}</Badge>}
              {data.targetId !== null && data.status !== 'publish' && objectType === 'post' && (
                <Badge variant="outline">{__('Draft')}</Badge>
              )}
            </div>
          </div>
          <LanguageSelect
            label={__('Translate into')}
            languages={languages.filter(({ code }) => code !== data.sourceLang)}
            value={targetLang}
            onChange={(code) => mayLeave() && navigate(`translate/${objectType}/${objectId}/${code}`)}
          />
          <ButtonGroup>
            <Button disabled={!canSave} onClick={() => save.mutate(undefined)}>
              {save.isPending && <Spinner />} {__('Save')}
            </Button>
            {objectType === 'post' && (
              <DropdownMenu>
                <DropdownMenuTrigger asChild>
                  <Button size="icon" aria-label={__('More ways to save')} disabled={broken || save.isPending || (!isDirty && data.targetId === null)}>
                    <ChevronDownIcon />
                  </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="min-w-48">
                  {data.canPublish && (
                    <DropdownMenuItem onSelect={() => save.mutate('publish')}>{__('Save and publish')}</DropdownMenuItem>
                  )}
                  <DropdownMenuItem onSelect={() => save.mutate('pending')}>{__('Save and submit for review')}</DropdownMenuItem>
                  <DropdownMenuItem onSelect={() => save.mutate('draft')}>{__('Save as draft')}</DropdownMenuItem>
                </DropdownMenuContent>
              </DropdownMenu>
            )}
          </ButtonGroup>
          <DropdownMenu>
            <DropdownMenuTrigger asChild>
              <Button size="icon" variant="ghost" aria-label={__('More')}>
                <EllipsisVerticalIcon />
              </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="min-w-52">
              {data.targetUrl && (
                <DropdownMenuItem asChild>
                  <a href={data.targetUrl} target="_blank" rel="noreferrer">
                    <ExternalLinkIcon /> {__('View translation')}
                  </a>
                </DropdownMenuItem>
              )}
              {data.targetEditUrl && (
                <DropdownMenuItem asChild>
                  <a href={data.targetEditUrl}>
                    <PencilIcon /> {__('Edit translation in WordPress')}
                  </a>
                </DropdownMenuItem>
              )}
              <DropdownMenuItem asChild>
                <a href={data.sourceEditUrl}>
                  <PencilIcon /> {__('Edit original in WordPress')}
                </a>
              </DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
        </div>
      </header>

      <div className="mx-auto w-full max-w-6xl flex-1 px-4 py-6 md:px-8">
        {data.isMirror ? (
          <Alert>
            <CopyIcon />
            <AlertTitle>{__('This translation is a copy of its original')}</AlertTitle>
            <AlertDescription>
              {__('To translate it, open it in WordPress and turn off "Same content as the original".')}
            </AlertDescription>
          </Alert>
        ) : units.length === 0 ? (
          <Nothing icon={CheckIcon} title={__('There is no text to translate')} />
        ) : (
          <>
            <div className="mb-4 flex flex-wrap items-center justify-between gap-4">
              <p className="hidden items-center gap-1.5 text-xs text-muted-foreground md:flex">
                <Kbd>{isMac ? '⌘' : 'Ctrl'}</Kbd>
                <Kbd>↵</Kbd> {__('next text')}
                <Kbd className="ms-3">{isMac ? '⌘' : 'Ctrl'}</Kbd>
                <Kbd>S</Kbd> {__('save')}
              </p>
              <div className="flex flex-wrap items-center gap-4">
                {config().hasAi &&
                  (suggest.isPending ? (
                    <Button size="sm" variant="outline" onClick={() => running.current?.abort()}>
                      <Spinner /> {__('Stop')}
                    </Button>
                  ) : (
                    empty.length > 0 && (
                      <Button size="sm" variant="outline" onClick={() => suggest.mutate(empty)}>
                        <SparklesIcon /> {_n('Suggest %s missing text', 'Suggest %s missing texts', empty.length)}
                      </Button>
                    )
                  ))}
                <div className="w-60">
                  <SwitchField label={__('Only what is not translated')} value={isFiltered} onChange={setIsFiltered} />
                </div>
              </div>
            </div>
            <div ref={list} className="divide-y overflow-hidden rounded-xl border">
              <div className="hidden grid-cols-2 gap-6 bg-muted/50 px-4 py-2 text-xs font-medium text-muted-foreground md:grid">
                <span>{sourceLanguage?.nativeName ?? data.sourceLang}</span>
                <span>{targetLanguage?.nativeName ?? targetLang}</span>
              </div>
              {shown.map((unit, index) => (
                <Row
                  key={unit.id}
                  unit={unit}
                  isFirstOfField={shown[index - 1]?.field !== unit.field}
                  value={value(unit)}
                  isChanged={changed.includes(unit)}
                  isSuggested={edits[unit.id] !== undefined && edits[unit.id] === suggested[unit.id]}
                  isWaiting={suggest.isPending && suggest.variables.includes(unit) && suggested[unit.id] === undefined}
                  onSuggest={config().hasAi && !suggest.isPending ? () => suggest.mutate([unit]) : undefined}
                  source={sourceLanguage}
                  target={targetLanguage}
                  onChange={(text) => setEdits((current) => ({ ...current, [unit.id]: text }))}
                  onNext={next}
                />
              ))}
              {shown.length === 0 && (
                <p className="flex items-center justify-center gap-2 p-10 text-success">
                  <CheckIcon className="size-4" /> {__('Everything is translated')}
                </p>
              )}
            </div>
            {isDirty && (
              <p className="mt-3 text-end text-xs text-muted-foreground" role="status">
                {_n('%s text not saved', '%s texts not saved', changed.length)}
              </p>
            )}
          </>
        )}
      </div>
    </div>
  );
}

interface RowProps {
  unit: Unit;
  isFirstOfField: boolean;
  value: string;
  isChanged: boolean;
  isSuggested: boolean;
  isWaiting: boolean;
  /** Missing while this is not possible. */
  onSuggest?: () => void;
  source?: Language;
  target?: Language;
  onChange: (text: string) => void;
  onNext: () => void;
}

function Row({ unit, isFirstOfField, value, isChanged, isSuggested, isWaiting, onSuggest, source, target, onChange, onNext }: RowProps) {
  const field = useRef<HTMLTextAreaElement>(null);
  const { isBroken, unused } = fromText(unit, value);
  const isEmpty = value.trim() === '';

  /** Puts a tag around the selection, or at the cursor. */
  const insert = (id: number) => {
    const area = field.current;
    const isSingle = unit.source.includes(`<x id="${id}"/>`);
    const [open, close = ''] = parts(unit, isSingle ? `<x id="${id}"/>` : `<g id="${id}"></g>`).map(({ text }) => text);
    const start = area?.selectionStart ?? value.length;
    const end = area?.selectionEnd ?? value.length;
    onChange(value.slice(0, start) + open + value.slice(start, end) + close + value.slice(end));
    area?.focus();
  };

  return (
    <div className="grid gap-3 p-4 md:grid-cols-2 md:gap-6">
      <div className="min-w-0 space-y-1.5">
        {isFirstOfField && <div className="text-xs font-medium text-muted-foreground">{fieldName(unit.field)}</div>}
        <p lang={source?.code} dir={source?.isRtl ? 'rtl' : 'ltr'} className="leading-relaxed break-words whitespace-pre-wrap">
          {parts(unit, unit.source).map(({ text, isTag }, index) =>
            isTag ? (
              <code key={index} className="mx-px rounded bg-muted px-1 font-mono text-xs text-muted-foreground">
                {text}
              </code>
            ) : (
              <span key={index}>{text}</span>
            )
          )}
        </p>
      </div>
      <div className="min-w-0 space-y-1.5">
        <Textarea
          ref={field}
          value={value}
          lang={target?.code}
          dir={target?.isRtl ? 'rtl' : 'ltr'}
          rows={1}
          className="min-h-9 leading-relaxed"
          aria-label={`${fieldName(unit.field)}: ${toText(unit, unit.source)}`}
          aria-invalid={isBroken}
          onChange={(event) => onChange(event.target.value)}
          onKeyDown={(event) => {
            if (event.key === 'Enter' && (event.metaKey || event.ctrlKey)) {
              event.preventDefault();
              onNext();
            }
          }}
        />
        <div className="flex min-h-6 flex-wrap items-center gap-1.5 text-xs text-muted-foreground">
          {isWaiting ? (
            <span className="flex items-center gap-1.5">
              <Spinner className="size-3.5" /> {__('Waiting for a suggestion')}
            </span>
          ) : (
            <Status unit={unit} isChanged={isChanged} isEmpty={isEmpty} isSuggested={isSuggested} />
          )}
          {isBroken && (
            <span role="alert" className="text-destructive">
              {__('A tag is not closed or used twice.')}
            </span>
          )}
          <span className="ms-auto flex items-center gap-1">
            {!isEmpty || unit.codes.length > 0
              ? unit.codes
                  .filter(({ id }) => unused.includes(id))
                  .map(({ id, name }) => (
                    <Tooltip key={id}>
                      <TooltipTrigger asChild>
                        <Button size="xs" variant="outline" className="font-mono" onClick={() => insert(id)}>
                          {`<${id}>`} {name}
                        </Button>
                      </TooltipTrigger>
                      <TooltipContent>{__('Insert this tag of the original')}</TooltipContent>
                    </Tooltip>
                  ))
              : null}
            {onSuggest && (
              <Button size="xs" variant="ghost" onClick={onSuggest}>
                <SparklesIcon /> {__('Suggest')}
              </Button>
            )}
            {isEmpty && (
              <Button size="xs" variant="ghost" onClick={() => onChange(toText(unit, unit.source))}>
                <CopyIcon /> {__('Copy original')}
              </Button>
            )}
          </span>
        </div>
      </div>
    </div>
  );
}

interface StatusProps {
  unit: Unit;
  isChanged: boolean;
  isEmpty: boolean;
  isSuggested: boolean;
}

function Status({ unit, isChanged, isEmpty, isSuggested }: StatusProps) {
  if (isSuggested) {
    return (
      <span className="flex items-center gap-1">
        <SparklesIcon className="size-3.5" /> {__('AI suggestion, please check')}
      </span>
    );
  }

  if (isChanged && !isEmpty) {
    return <span>{__('Not saved')}</span>;
  }

  if (unit.state === 'review') {
    return (
      <span className="flex items-center gap-1 text-warning">
        <HistoryIcon className="size-3.5" /> {__('Original changed')}
      </span>
    );
  }

  return unit.state === 'translated' ? (
    <span className="flex items-center gap-1 text-success">
      <CheckIcon className="size-3.5" /> {__('Translated')}
    </span>
  ) : (
    <span className="flex items-center gap-1">
      <CircleDashedIcon className="size-3.5" /> {__('Not translated')}
    </span>
  );
}

