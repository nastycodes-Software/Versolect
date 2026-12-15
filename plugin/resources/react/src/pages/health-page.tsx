import { useState } from 'react';
import { CheckIcon, CircleAlertIcon, RefreshCwIcon, TriangleAlertIcon } from 'lucide-react';
import { Confirm } from '@/components/confirm';
import { Page } from '@/components/page';
import { Failure, Loading, Nothing } from '@/components/states';
import { Button } from '@/components/ui/button';
import { Card, CardAction, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { useHealth, useRepair } from '@/hooks/queries';
import type { Problem, ProblemId } from '@/lib/api';
import { __, _n } from '@/lib/i18n';
import { href } from '@/lib/router';

interface Explanation {
  title: string;
  /** What it means, and what to do. */
  text: string;
  /** What the button does. */
  repair?: string;
}

const explanations = (): Record<ProblemId, Explanation> => ({
  'same-slug': {
    title: __('Two contents have the same address'),
    text: __('Only one of them opens. This can happen after an import.'),
    repair: __('The newer ones get a number at the end of their address. Links to them that somebody has saved can change.'),
  },
  'language-address': {
    title: __('A page has the address of a language'),
    text: __('Visitors see the home page of the language instead. Give the page another permalink.'),
  },
  domains: {
    title: __('A language has no domain of its own'),
    text: __('Enter a different domain for every language under Settings > Addresses.'),
  },
  'unknown-language': {
    title: __('Content in a language that does not exist here'),
    text: __('Nobody can find it. If you need the language, add it with the same code.'),
    repair: __('This content will belong to the default language, and will no longer be linked to translations.'),
  },
  'different-language': {
    title: __('Two different languages are stored for the same content'),
    text: __('This can happen after an import or a change in the database.'),
    repair: __('The language that visitors see now is kept. Imported content gets the language it had before.'),
  },
  'front-page': {
    title: __('The home page is not translated'),
    text: __('Visitors see the original there. Translate the page and publish it.'),
  },
  hreflang: {
    title: __('Search engines do not know the code of a language'),
    text: __('They ignore its links. They expect codes such as "de", "pt-br" or "zh-hans". A code cannot be changed, so add the language again if search engines matter to you.'),
  },
  originals: {
    title: __('It is not clear which content is the original'),
    text: __('Changes then do not reach the translations.'),
    repair: __('The oldest one becomes the original.'),
  },
  orphans: {
    title: __('Translations of content that no longer exists'),
    text: __('Something has deleted content without telling WordPress. Visitors do not notice it.'),
    repair: __('Only the leftover links are removed, no content.'),
  },
});

export default function HealthPage() {
  const { data, error, refetch, isFetching } = useHealth();

  return (
    <Page
      title={__('Health')}
      description={__('What keeps visitors or search engines from finding a translation.')}
      actions={
        <Button variant="outline" disabled={isFetching} onClick={() => void refetch()}>
          {isFetching ? <Spinner /> : <RefreshCwIcon />} {__('Check again')}
        </Button>
      }
    >
      {error ? (
        <Failure error={error} onRetry={() => void refetch()} />
      ) : !data ? (
        <Loading rows={3} />
      ) : data.length === 0 ? (
        <Nothing
          icon={CheckIcon}
          title={__('No problems found')}
          description={__('Addresses, languages and links between translations fit together.')}
        />
      ) : (
        <div className="space-y-4">
          {data.map((problem) => (
            <ProblemCard key={problem.id} problem={problem} />
          ))}
        </div>
      )}
    </Page>
  );
}

function ProblemCard({ problem }: { problem: Problem }) {
  const [isAsking, setIsAsking] = useState(false);
  const repair = useRepair();
  const { title, text, repair: effect } = explanations()[problem.id];
  const more = problem.count - problem.items.length;

  return (
    <Card size="sm">
      <CardHeader>
        <CardTitle className="flex items-center gap-2">
          {problem.isSerious ? (
            <CircleAlertIcon className="size-4 shrink-0 text-destructive" aria-label={__('Important')} />
          ) : (
            <TriangleAlertIcon className="size-4 shrink-0 text-warning" aria-label={__('Notice')} />
          )}
          {title}
          <span className="font-normal text-muted-foreground tabular-nums">{problem.count}</span>
        </CardTitle>
        <CardDescription>{text}</CardDescription>
        {problem.isRepairable && effect && (
          <CardAction>
            <Button size="sm" variant="outline" disabled={repair.isPending} onClick={() => setIsAsking(true)}>
              {repair.isPending && <Spinner />} {__('Repair')}
            </Button>
            <Confirm
              isOpen={isAsking}
              onClose={() => setIsAsking(false)}
              title={title}
              description={effect}
              action={__('Repair')}
              onConfirm={() => repair.mutate(problem.id)}
            />
          </CardAction>
        )}
      </CardHeader>
      <CardContent>
        <ul className="divide-y rounded-lg border text-sm">
          {problem.items.map((item) => (
            <li key={`${item.objectType}:${item.objectId}:${item.lang}`} className="flex items-center gap-3 px-3 py-2">
              <Name problem={problem.id} item={item} />
              <code className="ms-auto shrink-0 text-xs text-muted-foreground">{item.detail}</code>
            </li>
          ))}
        </ul>
        {more > 0 && <p className="mt-2 text-xs text-muted-foreground">{_n('and %s more', 'and %s more', more)}</p>}
      </CardContent>
    </Card>
  );
}

function Name({ problem, item }: { problem: ProblemId; item: Problem['items'][number] }) {
  const label = item.title || (item.objectType === 'group' ? __('Empty group') : `#${item.objectId}`);
  const target =
    problem === 'front-page'
      ? href(`translate/post/${item.objectId}/${item.lang}`)
      : problem === 'domains'
        ? href('settings/addresses')
        : problem === 'hreflang'
          ? href('languages')
          : item.editUrl;

  return target ? (
    <a href={target} className="truncate font-medium underline-offset-4 hover:underline">
      {label}
    </a>
  ) : (
    <span className="truncate font-medium">{label}</span>
  );
}
