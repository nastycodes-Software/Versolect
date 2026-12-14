import { Failure, Loading } from '@/components/states';
import { Badge } from '@/components/ui/badge';
import { Item, ItemActions, ItemContent, ItemDescription, ItemGroup, ItemTitle } from '@/components/ui/item';
import { useIntegrations } from '@/hooks/queries';
import type { Integration } from '@/lib/api';
import { __ } from '@/lib/i18n';

/** Plugins that Versolect works together with. */
export function Integrations() {
  const { data, error, refetch } = useIntegrations();

  if (error) {
    return <Failure error={error} onRetry={() => void refetch()} />;
  }

  if (!data) {
    return <Loading />;
  }

  return (
    <ItemGroup className="gap-2">
      {data.map((integration) => (
        <Item key={integration.name} variant="outline" size="sm" role="listitem">
          <ItemContent>
            <ItemTitle>{integration.name}</ItemTitle>
            <ItemDescription>
              {integration.version
                ? __('Version %s', integration.version)
                : __('From version %s', integration.requires)}
            </ItemDescription>
          </ItemContent>
          <ItemActions>
            <State integration={integration} />
          </ItemActions>
        </Item>
      ))}
    </ItemGroup>
  );
}

function State({ integration: { version, requires, isActive } }: { integration: Integration }) {
  if (isActive) {
    return <Badge>{__('Connected')}</Badge>;
  }

  return version ? (
    <Badge variant="destructive">{__('Needs version %s', requires)}</Badge>
  ) : (
    <Badge variant="outline">{__('Not active')}</Badge>
  );
}
