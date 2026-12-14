import { useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { ArrowLeftRightIcon, DownloadIcon, UploadIcon } from 'lucide-react';
import { toast } from 'sonner';
import { DropZone } from '@/components/drop-zone';
import { LanguageName } from '@/components/language-name';
import { SwitchField } from '@/components/switch-field';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { api, type ExportPayload } from '@/lib/api';
import { download, readText } from '@/lib/files';
import { __, _n } from '@/lib/i18n';

/** Takes languages and settings to another site, or keeps a copy of them. */
export function SettingsTransfer() {
  const client = useQueryClient();
  const [isOpen, setIsOpen] = useState(false);
  const [payload, setPayload] = useState<ExportPayload | null>(null);
  const [withLanguages, setWithLanguages] = useState(true);
  const [withSettings, setWithSettings] = useState(true);
  const [errors, setErrors] = useState<string[]>([]);

  const save = useMutation({
    mutationFn: api.exportData,
    onSuccess: (data) =>
      download(`versolect-${data.exportedAt.slice(0, 10)}.json`, JSON.stringify(data, null, 2), 'application/json'),
  });
  const load = useMutation({
    mutationFn: api.importData,
    onSuccess: async (failed) => {
      await client.invalidateQueries();
      setErrors(failed);
      if (failed.length === 0) {
        toast.success(__('Import finished.'));
        close();
      }
    },
  });

  const close = () => {
    setIsOpen(false);
    setPayload(null);
    setErrors([]);
  };

  const read = async ([file]: File[]) => {
    setErrors([]);
    try {
      const data = JSON.parse(await readText(file)) as Partial<ExportPayload> | null;
      if (!data?.settings && !Array.isArray(data?.languages)) {
        throw new Error();
      }
      setPayload({ version: '', exportedAt: '', ...data });
      setWithLanguages(!!data.languages?.length);
      setWithSettings(!!data.settings);
    } catch {
      setPayload(null);
      setErrors([__('This file was not exported by Versolect.')]);
    }
  };

  return (
    <>
      <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <Button variant="outline">
            <ArrowLeftRightIcon /> {__('Transfer')}
          </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" className="min-w-52">
          <DropdownMenuItem onSelect={() => save.mutate()}>
            <DownloadIcon /> {__('Export languages and settings')}
          </DropdownMenuItem>
          <DropdownMenuItem onSelect={() => setIsOpen(true)}>
            <UploadIcon /> {__('Import')}
          </DropdownMenuItem>
        </DropdownMenuContent>
      </DropdownMenu>

      <Dialog open={isOpen} onOpenChange={(open) => !open && close()}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle>{__('Import languages and settings')}</DialogTitle>
            <DialogDescription>{__('Existing languages with the same code are changed. No content is changed.')}</DialogDescription>
          </DialogHeader>
          {errors.length > 0 && (
            <Alert variant="destructive">
              <AlertTitle>{__('Not everything could be imported.')}</AlertTitle>
              <AlertDescription>
                <ul>
                  {errors.map((error, index) => (
                    <li key={index}>{error}</li>
                  ))}
                </ul>
              </AlertDescription>
            </Alert>
          )}
          {payload ? (
            <div className="space-y-4">
              <SwitchField
                label={__('Languages')}
                description={_n('%s language', '%s languages', payload.languages?.length ?? 0)}
                value={withLanguages}
                onChange={setWithLanguages}
                isDisabled={!payload.languages?.length}
              />
              {withLanguages && (
                <div className="flex flex-wrap gap-x-4 gap-y-1 text-muted-foreground">
                  {payload.languages?.map((language) => <LanguageName key={language.code} language={language} />)}
                </div>
              )}
              <SwitchField label={__('Settings')} value={withSettings} onChange={setWithSettings} isDisabled={!payload.settings} />
            </div>
          ) : (
            <DropZone label={__('Exported file')} accept=".json,application/json" onFiles={(files) => void read(files)}>
              <UploadIcon />
              <span className="font-medium">{__('Drop the exported file here, or click to choose it')}</span>
            </DropZone>
          )}
          <DialogFooter>
            <Button variant="outline" onClick={close}>
              {__('Cancel')}
            </Button>
            <Button
              disabled={!payload || load.isPending || (!withLanguages && !withSettings)}
              onClick={() =>
                payload &&
                load.mutate({
                  ...payload,
                  languages: withLanguages ? payload.languages : undefined,
                  settings: withSettings ? payload.settings : undefined,
                  guidance: withSettings ? payload.guidance : undefined,
                })
              }
            >
              {load.isPending && <Spinner />} {__('Import')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  );
}
