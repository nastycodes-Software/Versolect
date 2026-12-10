import { useEffect, useRef, useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { TriangleAlertIcon } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Item, ItemActions, ItemContent, ItemDescription, ItemGroup, ItemTitle } from '@/components/ui/item';
import { Spinner } from '@/components/ui/spinner';
import { useJobs } from '@/hooks/queries';
import { api } from '@/lib/api';
import { __, _n } from '@/lib/i18n';

const name = (type: string): string =>
  ({
    translate: __('Create translations'),
    resync: __('Update translations'),
    import: __('Import translations'),
    'ai-translate': __('Draft with AI'),
  })[type] ?? type;

/** Shows work in the background, and lets the user repeat or dismiss what failed. */
export function JobStatus() {
  const client = useQueryClient();
  const [isOpen, setIsOpen] = useState(false);
  const { data } = useJobs();
  const options = { onSuccess: () => client.invalidateQueries({ queryKey: ['jobs'] }) };
  const retry = useMutation({ mutationFn: api.retryJob, ...options });
  const discard = useMutation({ mutationFn: api.discardJob, ...options });

  const open = (data?.pending ?? 0) + (data?.running ?? 0);
  const failed = data?.failed ?? 0;
  const wasOpen = useRef(false);

  useEffect(() => {
    if (wasOpen.current && open === 0) {
      // Coverage and lists have changed, but not what somebody is typing.
      void client.invalidateQueries({ predicate: ({ queryKey }) => queryKey[0] !== 'jobs' && queryKey[1] !== 'texts' });
    }
    wasOpen.current = open > 0;
  }, [client, open]);

  return (
    <>
      {open > 0 && (
        <span role="status" className="flex items-center gap-2 px-2 text-xs text-muted-foreground">
          <Spinner aria-hidden="true" role="presentation" />
          {_n('%s background task', '%s background tasks', open)}
        </span>
      )}
      {failed > 0 && (
        <Button size="sm" variant="destructive" onClick={() => setIsOpen(true)}>
          <TriangleAlertIcon /> {_n('%s failed', '%s failed', failed)}
        </Button>
      )}
      <Dialog open={isOpen && failed > 0} onOpenChange={setIsOpen}>
        <DialogContent className="sm:max-w-2xl">
          <DialogHeader>
            <DialogTitle>{__('Failed background tasks')}</DialogTitle>
            <DialogDescription>{__('Try them again, or dismiss them.')}</DialogDescription>
          </DialogHeader>
          <ItemGroup className="max-h-96 gap-2 overflow-y-auto">
            {data?.errors.map(({ id, type, payload, error, failedAt }) => (
              <Item key={id} variant="outline" role="listitem">
                <ItemContent>
                  <ItemTitle>
                    {name(type)}
                    {typeof payload.objectId === 'number' && ` · #${payload.objectId}`}
                    {typeof payload.language === 'string' && ` · ${payload.language}`}
                  </ItemTitle>
                  <ItemDescription>
                    {error} · {new Date(failedAt).toLocaleString()}
                  </ItemDescription>
                </ItemContent>
                <ItemActions>
                  <Button size="sm" variant="ghost" onClick={() => discard.mutate(id)}>
                    {__('Dismiss')}
                  </Button>
                  <Button size="sm" variant="outline" onClick={() => retry.mutate(id)}>
                    {__('Try again')}
                  </Button>
                </ItemActions>
              </Item>
            ))}
          </ItemGroup>
        </DialogContent>
      </Dialog>
    </>
  );
}
