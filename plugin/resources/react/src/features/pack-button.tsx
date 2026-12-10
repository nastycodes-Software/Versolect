import { DownloadIcon } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useInstallPack } from '@/hooks/queries';
import { __ } from '@/lib/i18n';

/** Installs the translation of WordPress itself. */
export function PackButton({ code }: { code: string }) {
  const install = useInstallPack();

  return (
    <Button size="sm" variant="outline" disabled={install.isPending} onClick={() => install.mutate(code)}>
      {install.isPending ? <Spinner /> : <DownloadIcon />} {__('Install')}
    </Button>
  );
}
