import { CoffeeIcon } from 'lucide-react';
import { SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { About } from '@/features/about';
import { __ } from '@/lib/i18n';

const WEBSITE = 'https://nasty.codes';
const COFFEE = 'https://buymeacoffee.com/nastycodes';

/** Who made the plugin, and its version: the last line of every view. */
export function MadeBy() {
  // Only the name is a link, wherever a language puts it.
  const [before, after] = __('Made by %s').split('%s');

  return (
    <footer className="flex shrink-0 flex-wrap justify-between gap-x-4 border-t px-4 py-1.5 text-xs text-muted-foreground">
      <span>
        {before}
        <a
          href={WEBSITE}
          target="_blank"
          rel="noreferrer"
          className="rounded-sm underline underline-offset-4 outline-hidden hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring"
        >
          nasty.codes Software
        </a>
        {after}
      </span>
      <About />
    </footer>
  );
}

/** A way to support the plugin. Only its icon is left in the narrow sidebar. */
export function Support() {
  return (
    <SidebarMenu>
      <SidebarMenuItem>
        <SidebarMenuButton
          asChild
          size="lg"
          tooltip={__('Buy me a coffee')}
          className="border bg-background group-data-[collapsible=icon]:border-transparent group-data-[collapsible=icon]:bg-transparent"
        >
          <a href={COFFEE} target="_blank" rel="noreferrer">
            <span className="flex size-8 shrink-0 items-center justify-center rounded-md bg-sidebar-primary/10 text-sidebar-primary group-data-[collapsible=icon]:size-7.5">
              <CoffeeIcon />
            </span>
            <span className="grid min-w-0 flex-1 leading-tight group-data-[collapsible=icon]:sr-only">
              <span className="truncate font-medium">{__('Buy me a coffee')}</span>{' '}
              <span className="truncate text-xs text-muted-foreground">{__('Support Versolect')}</span>
            </span>
          </a>
        </SidebarMenuButton>
      </SidebarMenuItem>
    </SidebarMenu>
  );
}
