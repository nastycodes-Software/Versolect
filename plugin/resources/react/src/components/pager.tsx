import { ChevronLeftIcon, ChevronRightIcon } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { ButtonGroup } from '@/components/ui/button-group';
import { __, formatNumber } from '@/lib/i18n';

interface PagerProps {
  page: number;
  pages: number;
  onChange: (page: number) => void;
}

export function Pager({ page, pages, onChange }: PagerProps) {
  if (pages < 2) {
    return null;
  }

  return (
    <nav className="flex items-center justify-end gap-3 text-muted-foreground" aria-label={__('Pages')}>
      <span className="tabular-nums">{__('Page %1$s of %2$s', formatNumber(page), formatNumber(pages))}</span>
      <ButtonGroup>
        <Button size="icon" variant="outline" aria-label={__('Previous page')} disabled={page <= 1} onClick={() => onChange(page - 1)}>
          <ChevronLeftIcon />
        </Button>
        <Button size="icon" variant="outline" aria-label={__('Next page')} disabled={page >= pages} onClick={() => onChange(page + 1)}>
          <ChevronRightIcon />
        </Button>
      </ButtonGroup>
    </nav>
  );
}
