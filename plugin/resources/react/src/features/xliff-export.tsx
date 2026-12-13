import { useState } from 'react';
import { useMutation } from '@tanstack/react-query';
import { DownloadIcon } from 'lucide-react';
import { toast } from 'sonner';
import { Choice } from '@/components/choice';
import { LanguageName } from '@/components/language-name';
import { Loading } from '@/components/states';
import { SwitchField } from '@/components/switch-field';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Item, ItemActions, ItemContent, ItemDescription, ItemGroup, ItemTitle } from '@/components/ui/item';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { useStatistics } from '@/hooks/queries';
import { api, type ExchangeItem, type Language, type XliffExport } from '@/lib/api';
import { config } from '@/lib/config';
import { download } from '@/lib/files';
import { __, _n } from '@/lib/i18n';

const MEDIA = 'media';
const STRINGS = 'strings';

/** Items chosen in a list of posts or terms: "?export=post:12,15". */
export function selectedItems(search = window.location.search): ExchangeItem[] {
  const match = /^(post|term):([\d,]+)$/.exec(new URLSearchParams(search).get('export') ?? '');

  return match
    ? match[2]
        .split(',')
        .filter(Boolean)
        .map((id) => ({ type: match[1] === 'term' ? 'term' : 'post', id: Number(id) }))
    : [];
}

export function ExportCard({ languages, selected }: { languages: Language[]; selected: ExchangeItem[] }) {
  const [items, setItems] = useState(selected);
  const [targets, setTargets] = useState<string[]>(() =>
    languages.filter(({ isDefault }) => !isDefault).map(({ code }) => code)
  );
  const [contents, setContents] = useState<string[] | null>(null);
  const [onlyMissing, setOnlyMissing] = useState(true);
  const [version, setVersion] = useState<XliffExport['version']>('1.2');
  const { data: statistics, isPending } = useStatistics();

  const options = [
    ...(statistics?.types ?? []).map(({ objectType, subtype, label }) => ({ key: `${objectType}:${subtype}`, label })),
    { key: MEDIA, label: __('Media texts') },
    ...(config().canManage ? [{ key: STRINGS, label: __('Site texts') }] : []),
  ];
  // Everything, until the user chooses.
  const chosen = contents ?? options.map(({ key }) => key);
  const named = (prefix: string) =>
    chosen.filter((key) => key.startsWith(prefix)).map((key) => key.slice(prefix.length));

  const run = useMutation({
    mutationFn: () =>
      api.exportXliff({
        targetLangs: targets,
        version,
        onlyMissing,
        ...(items.length > 0
          ? { items }
          : {
              postTypes: named('post:'),
              taxonomies: named('term:'),
              media: chosen.includes(MEDIA),
              strings: chosen.includes(STRINGS),
            }),
      }),
    onSuccess: ({ files }) => {
      files.forEach(({ name, content }) => download(name, content, 'application/xliff+xml'));
      if (files.length === 0) {
        toast.info(__('There is nothing to translate.'));
      }
    },
  });
  const files = run.data?.files ?? [];

  return (
    <Card>
      <CardHeader>
        <CardTitle>{__('Export')}</CardTitle>
        <CardDescription>{__('One file for each language.')}</CardDescription>
      </CardHeader>
      <CardContent className="space-y-6">
        <Choice
          label={__('Languages')}
          options={languages.map((language) => ({ key: language.code, label: <LanguageName language={language} /> }))}
          chosen={targets}
          onChange={setTargets}
        />
        {items.length > 0 ? (
          <Item variant="muted">
            <ItemContent>
              <ItemTitle>{_n('%s selected item', '%s selected items', items.length)}</ItemTitle>
            </ItemContent>
            <ItemActions>
              <Button size="sm" variant="ghost" onClick={() => setItems([])}>
                {__('Choose something else')}
              </Button>
            </ItemActions>
          </Item>
        ) : isPending ? (
          <Loading rows={1} />
        ) : (
          <Choice label={__('Content')} options={options} chosen={chosen} onChange={setContents} />
        )}
        <SwitchField
          label={__('Only what is not translated yet')}
          description={__('Otherwise the files also contain existing translations, for review.')}
          value={onlyMissing}
          onChange={setOnlyMissing}
        />
        {files.length > 0 && (
          <ItemGroup className="gap-2">
            {files.map(({ name, content, units, words }) => (
              <Item key={name} variant="outline" size="sm" role="listitem">
                <ItemContent className="min-w-0">
                  <ItemTitle className="w-full truncate">{name}</ItemTitle>
                  <ItemDescription>
                    {_n('%s text', '%s texts', units)}, {_n('%s word to translate', '%s words to translate', words)}
                  </ItemDescription>
                </ItemContent>
                <ItemActions>
                  <Button size="sm" variant="ghost" onClick={() => download(name, content, 'application/xliff+xml')}>
                    {__('Save again')}
                  </Button>
                </ItemActions>
              </Item>
            ))}
          </ItemGroup>
        )}
      </CardContent>
      <CardFooter className="justify-between gap-4">
        <Select value={version} onValueChange={(value: XliffExport['version']) => setVersion(value)}>
          <SelectTrigger aria-label={__('Format')}>
            <SelectValue />
          </SelectTrigger>
          <SelectContent position="popper">
            <SelectItem value="1.2">XLIFF 1.2</SelectItem>
            <SelectItem value="2.1">XLIFF 2.1</SelectItem>
          </SelectContent>
        </Select>
        <Button
          onClick={() => run.mutate()}
          disabled={run.isPending || targets.length === 0 || (items.length === 0 && (isPending || chosen.length === 0))}
        >
          {run.isPending ? <Spinner /> : <DownloadIcon />} {__('Export')}
        </Button>
      </CardFooter>
    </Card>
  );
}
