import { useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { CheckIcon, CircleXIcon, MinusIcon, PencilIcon, PlusIcon, UploadIcon, type LucideIcon } from 'lucide-react';
import { toast } from 'sonner';
import { DropZone } from '@/components/drop-zone';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Item, ItemActions, ItemContent, ItemDescription, ItemGroup, ItemTitle } from '@/components/ui/item';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { api, type Language, type XliffImport, type XliffResult } from '@/lib/api';
import { readText } from '@/lib/files';
import { __, _n } from '@/lib/i18n';

type Status = NonNullable<XliffImport['status']> | 'keep';

interface Loaded {
  name: string;
  content: string;
}

interface Outcome {
  isPreview: boolean;
  queued: number;
  results: (XliffResult & { file: string; language: string })[];
}

interface Look {
  preview: string;
  done: string;
  icon: LucideIcon;
  variant: 'secondary' | 'outline' | 'destructive';
}

const looks = (): Record<XliffResult['result'], Look> => ({
  created: { preview: __('New translation'), done: __('Created'), icon: PlusIcon, variant: 'secondary' },
  updated: { preview: __('Will change'), done: __('Updated'), icon: PencilIcon, variant: 'secondary' },
  unchanged: { preview: __('No change'), done: __('No change'), icon: MinusIcon, variant: 'outline' },
  failed: { preview: __('Not possible'), done: __('Failed'), icon: CircleXIcon, variant: 'destructive' },
});

/** Shows what files would change before anything is saved. */
export function ImportCard({ languages }: { languages: Language[] }) {
  const client = useQueryClient();
  const [files, setFiles] = useState<Loaded[]>([]);
  const [status, setStatus] = useState<Status>('keep');
  const [outcome, setOutcome] = useState<Outcome | null>(null);

  const reset = () => {
    setFiles([]);
    setOutcome(null);
  };

  const run = useMutation({
    mutationFn: async ({ loaded, dryRun }: { loaded: Loaded[]; dryRun: boolean }): Promise<Outcome> => {
      const total: Outcome = { isPreview: dryRun, queued: 0, results: [] };

      // One after another: files can belong to the same content.
      for (const { name, content } of loaded) {
        const { queued, results, targetLang } = await api
          .importXliff({ content, dryRun, ...(status === 'keep' ? {} : { status }) })
          .catch((error: Error) => {
            throw new Error(`${name}: ${error.message}`);
          });
        const code = targetLang.toLowerCase().replace(/_/g, '-');
        const language = languages.find((one) => one.locale.toLowerCase().replace(/_/g, '-') === code || one.code === code);
        total.queued += queued;
        total.results.push(...results.map((result) => ({ ...result, file: name, language: language?.nativeName ?? targetLang })));
      }

      return total;
    },
    onSuccess: (result) => {
      setOutcome(result);
      if (!result.isPreview) {
        setFiles([]);
        toast.success(result.queued > 0 ? __('The import continues in the background.') : __('Import finished.'));
        void client.invalidateQueries();
      }
    },
    onError: reset,
  });

  const load = async (list: File[]) => {
    try {
      const loaded = await Promise.all(list.map(async (file) => ({ name: file.name, content: await readText(file) })));
      setFiles(loaded);
      setOutcome(null);
      run.mutate({ loaded, dryRun: true });
    } catch {
      toast.error(__('The files could not be read.'));
    }
  };

  const changes = outcome?.results.filter(({ result }) => result === 'created' || result === 'updated').length ?? 0;
  const outdated = outcome?.results.reduce((sum, result) => sum + result.outdated, 0) ?? 0;

  return (
    <Card>
      <CardHeader>
        <CardTitle>{__('Import')}</CardTitle>
        <CardDescription>{__('You see what changes before anything is saved.')}</CardDescription>
      </CardHeader>
      <CardContent className="space-y-4">
        <DropZone
          label={__('Translated files')}
          accept=".xlf,.xliff,.xml"
          isMultiple
          isDisabled={run.isPending}
          onFiles={(list) => void load(list)}
        >
          {run.isPending ? <Spinner /> : <UploadIcon />}
          <span className="font-medium">
            {files.length > 0 ? files.map(({ name }) => name).join(', ') : __('Drop translated files here, or click to choose them')}
          </span>
          <span className="text-xs text-muted-foreground">XLIFF 1.2, 2.x</span>
        </DropZone>

        {outcome && outcome.results.length > 0 && (
          <ItemGroup className="max-h-96 gap-2 overflow-y-auto">
            {outcome.results.map((result) => {
              const { preview, done, icon: Icon, variant } = looks()[result.result];

              return (
                <Item key={`${result.file}:${result.type}:${result.id}`} variant="outline" size="sm" role="listitem">
                  <ItemContent className="min-w-0">
                    <ItemTitle className="w-full truncate">
                      {result.editUrl && !outcome.isPreview ? (
                        <a href={result.editUrl} className="hover:underline">
                          {result.title || `#${result.id}`}
                        </a>
                      ) : (
                        result.title || `#${result.id}`
                      )}
                    </ItemTitle>
                    <ItemDescription>
                      {result.message || `${result.language} · ${_n('%s text', '%s texts', result.texts)}`}
                      {result.outdated > 0 && ` · ${_n('%s skipped', '%s skipped', result.outdated)}`}
                    </ItemDescription>
                  </ItemContent>
                  <ItemActions>
                    <Badge variant={variant}>
                      <Icon /> {outcome.isPreview ? preview : done}
                    </Badge>
                  </ItemActions>
                </Item>
              );
            })}
          </ItemGroup>
        )}
        {outcome && !outcome.isPreview && outcome.results.length === 0 && outcome.queued > 0 && (
          <p className="flex items-center gap-2 text-muted-foreground">
            <CheckIcon className="size-4" /> {_n('%s item is being imported.', '%s items are being imported.', outcome.queued)}
          </p>
        )}
        {outdated > 0 && (
          <p className="text-xs text-muted-foreground">
            {__('Skipped texts no longer fit, because the original or the translation has changed since the export.')}
          </p>
        )}
      </CardContent>

      {outcome?.isPreview && (
        <CardFooter className="flex-wrap justify-between gap-3">
          <Select value={status} onValueChange={(value: Status) => setStatus(value)}>
            <SelectTrigger aria-label={__('Status of translated posts')}>
              <SelectValue />
            </SelectTrigger>
            <SelectContent position="popper">
              <SelectItem value="keep">{__('New translations as drafts')}</SelectItem>
              <SelectItem value="pending">{__('Submit for review')}</SelectItem>
              <SelectItem value="publish">{__('Publish')}</SelectItem>
            </SelectContent>
          </Select>
          <div className="flex gap-2">
            <Button variant="ghost" onClick={reset}>
              {__('Cancel')}
            </Button>
            <Button
              disabled={run.isPending || (changes === 0 && status === 'keep')}
              onClick={() => run.mutate({ loaded: files, dryRun: false })}
            >
              {__('Import')}
            </Button>
          </div>
        </CardFooter>
      )}
    </Card>
  );
}
