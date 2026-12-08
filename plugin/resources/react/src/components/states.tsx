import type { ReactNode } from 'react';
import { CircleAlertIcon, type LucideIcon } from 'lucide-react';
import { Alert, AlertAction, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Empty, EmptyContent, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from '@/components/ui/empty';
import { Skeleton } from '@/components/ui/skeleton';
import { __ } from '@/lib/i18n';

export function Loading({ rows = 5 }: { rows?: number }) {
  return (
    <div className="space-y-2" role="status" aria-label={__('Loading')}>
      {Array.from({ length: rows }, (_, index) => (
        <Skeleton key={index} className="h-14" />
      ))}
    </div>
  );
}

interface NothingProps {
  icon: LucideIcon;
  title: string;
  description?: string;
  children?: ReactNode;
}

export function Nothing({ icon: Icon, title, description, children }: NothingProps) {
  return (
    <Empty className="border">
      <EmptyHeader>
        <EmptyMedia variant="icon" className="bg-brand/10 text-brand">
          <Icon />
        </EmptyMedia>
        <EmptyTitle>{title}</EmptyTitle>
        {description && <EmptyDescription>{description}</EmptyDescription>}
      </EmptyHeader>
      {children && <EmptyContent>{children}</EmptyContent>}
    </Empty>
  );
}

export function Failure({ error, onRetry }: { error: Error; onRetry: () => void }) {
  return (
    <Alert variant="destructive">
      <CircleAlertIcon />
      <AlertTitle>{__('This could not be loaded.')}</AlertTitle>
      <AlertDescription>{error.message}</AlertDescription>
      <AlertAction>
        <Button size="sm" variant="outline" onClick={onRetry}>
          {__('Try again')}
        </Button>
      </AlertAction>
    </Alert>
  );
}
