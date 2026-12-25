import { useState, type ReactNode } from 'react';
import { CheckIcon, CopyIcon } from 'lucide-react';
import { Logo } from '@/components/logo';
import { Button } from '@/components/ui/button';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from '@/components/ui/dialog';
import { build } from '@/lib/build';
import { config } from '@/lib/config';
import { __ } from '@/lib/i18n';
import { Update } from './update';

const RELEASES = 'https://github.com/nastycodes-Software/Versolect/releases/tag';
const LICENSE = 'https://www.gnu.org/licenses/gpl-2.0.html';

/** The version, which opens a dialog that tells exactly what is installed. */
export function About() {
  const { version, system, update } = config();
  const [isCopied, setIsCopied] = useState(false);
  const name = build && (build.number ? `#${build.number} (${build.commit})` : build.commit);

  const copy = async () => {
    // In English, because it is for reports of errors.
    const lines = [
      `Versolect ${version}`,
      build && `Build ${name}${build.isModified ? ', modified' : ''}, ${build.date}`,
      system && `WordPress ${system.wordpress}`,
      system && `PHP ${system.php}`,
    ];
    await navigator.clipboard.writeText(lines.filter(Boolean).join('\n'));
    setIsCopied(true);
  };

  return (
    <Dialog onOpenChange={() => setIsCopied(false)}>
      <DialogTrigger className="cursor-pointer rounded-sm underline-offset-4 outline-hidden hover:text-foreground hover:underline focus-visible:ring-2 focus-visible:ring-ring">
        {__('Version %s', version)}
      </DialogTrigger>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <div className="flex items-center gap-3">
            <Logo className="size-10 shrink-0" />
            <div className="grid gap-1.5">
              <DialogTitle>{__('About Versolect')}</DialogTitle>
              <DialogDescription>{__('Multilingual websites with WordPress.')}</DialogDescription>
            </div>
          </div>
        </DialogHeader>
        <dl className="grid grid-cols-[auto_minmax(0,1fr)] gap-x-6 gap-y-2 rounded-lg border p-3">
          <Fact name={__('Version')}>{version}</Fact>
          {build && (
            <>
              <Fact name={__('Build')}>
                {build.number ? (
                  <a
                    href={`${RELEASES}/v${version}`}
                    target="_blank"
                    rel="noreferrer"
                    className="font-mono text-xs underline underline-offset-4"
                  >
                    {name}
                  </a>
                ) : (
                  // Nobody else has what was built here, so there is no release.
                  <span className="font-mono text-xs">{build.isModified ? __('%s, with local changes', build.commit) : name}</span>
                )}
                <span className="block text-xs text-muted-foreground" lang="en" dir="ltr">
                  {build.subject}
                </span>
              </Fact>
              <Fact name={__('Date')}>
                {new Date(build.date).toLocaleString(document.documentElement.lang || undefined, {
                  dateStyle: 'medium',
                  timeStyle: 'short',
                })}
              </Fact>
            </>
          )}
          {system && (
            <>
              <Fact name="WordPress">{system.wordpress}</Fact>
              <Fact name="PHP">{system.php}</Fact>
            </>
          )}
          <Fact name={__('License')}>
            <a href={LICENSE} target="_blank" rel="noreferrer" className="underline underline-offset-4">
              GPLv2 or later
            </a>
          </Fact>
        </dl>
        {update && <Update config={update} />}
        {/* Browsers only allow it on pages with HTTPS. */}
        {'clipboard' in navigator && (
          <DialogFooter>
            <Button variant="outline" onClick={() => void copy()}>
              {isCopied ? <CheckIcon /> : <CopyIcon />} {isCopied ? __('Copied') : __('Copy details')}
            </Button>
          </DialogFooter>
        )}
      </DialogContent>
    </Dialog>
  );
}

function Fact({ name, children }: { name: string; children: ReactNode }) {
  return (
    <>
      <dt className="text-muted-foreground">{name}</dt>
      <dd className="break-words">{children}</dd>
    </>
  );
}
