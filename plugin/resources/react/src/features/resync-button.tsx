import { useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { RefreshCwIcon } from 'lucide-react';
import { toast } from 'sonner';
import { Confirm } from '@/components/confirm';
import { Button } from '@/components/ui/button';
import { Item, ItemActions, ItemContent, ItemDescription } from '@/components/ui/item';
import { api } from '@/lib/api';
import { __ } from '@/lib/i18n';

/** Applies the synchronization settings to translations that already exist. */
export function ResyncButton() {
  const client = useQueryClient();
  const [isAsking, setIsAsking] = useState(false);
  const resync = useMutation({
    mutationFn: api.resyncAll,
    onSuccess: ({ queued }) => {
      toast.success(queued === 0 ? __('There are no translations yet.') : __('The translations are being updated in the background.'));
      return client.invalidateQueries({ queryKey: ['jobs'] });
    },
  });

  return (
    <Item variant="muted">
      <ItemContent>
        <ItemDescription>{__('Existing translations follow with the next change of an original.')}</ItemDescription>
      </ItemContent>
      <ItemActions>
        <Button size="sm" variant="outline" disabled={resync.isPending} onClick={() => setIsAsking(true)}>
          <RefreshCwIcon /> {__('Update now')}
        </Button>
      </ItemActions>
      <Confirm
        isOpen={isAsking}
        onClose={() => setIsAsking(false)}
        title={__('Update all translations?')}
        description={__('The originals replace these fields in all their translations.')}
        action={__('Replace')}
        onConfirm={() => resync.mutate()}
      />
    </Item>
  );
}
