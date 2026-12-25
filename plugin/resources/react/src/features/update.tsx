import { useEffect, useState } from 'react';
import { DownloadIcon } from 'lucide-react';
import { Button } from '@/components/ui/button';
import type { Config as Everything } from '@/lib/config';
import { __ } from '@/lib/i18n';

type Config = NonNullable<Everything['update']>;
interface Release { version: string; url: string }

/** `versolect_update` looks for a release, `update-plugin` of WordPress installs it. */
async function ask<T>({ url, plugin, nonce }: Config, action: 'versolect_update' | 'update-plugin'): Promise<T | undefined> {
  const response = await fetch(url, { method: 'POST', body: new URLSearchParams({ action, plugin, slug: 'versolect', _ajax_nonce: nonce }) });
  const answer = await response.json() as { success?: boolean; data?: T & { errorMessage?: string } };
  if (!answer.success) throw new Error(answer.data?.errorMessage);
  return answer.data;
}

/** Whether there is a new version, and the button that installs it. */
export function Update({ config }: { config: Config }) {
  /** Undefined while it is looking, null if there is none. */
  const [release, setRelease] = useState<Release | null>();
  const [error, setError] = useState('');
  const [installing, setInstalling] = useState(false);

  useEffect(() => {
    ask<Release>(config, 'versolect_update').then((found) => setRelease(found ?? null), () => setError(__('Could not look for a new version.')));
  }, [config]);

  const install = async () => {
    setError('');
    setInstalling(true);
    try {
      await ask(config, 'update-plugin');
      // For the new scripts.
      window.location.reload();
    } catch (reason) {
      setError((reason instanceof Error && !(reason instanceof SyntaxError || reason instanceof TypeError) && reason.message) || __('The new version could not be installed.'));
      setInstalling(false);
    }
  };

  return (
    <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
      <div role="status" className="min-w-0 flex-1">
        {release && (
          <p>
            {__('Version %s is available.', release.version)}{' '}
            <a href={release.url} target="_blank" rel="noreferrer" className="underline underline-offset-4">{__('What is new')}</a>
          </p>
        )}
        {release === null && __('This is the newest version.')}
        {release === undefined && !error && __('Looking for a new version…')}
        {error && <p className="text-destructive">{error}</p>}
      </div>
      {release && (
        <Button size="sm" disabled={installing} aria-busy={installing} onClick={() => void install()}>
          <DownloadIcon /> {installing ? __('Installing…') : __('Install')}
        </Button>
      )}
    </div>
  );
}
