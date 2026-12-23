import { Logo } from '@/components/logo';
import {
  Sidebar,
  SidebarContent,
  SidebarFooter,
  SidebarGroup,
  SidebarGroupContent,
  SidebarGroupLabel,
  SidebarHeader,
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
  useSidebar,
} from '@/components/ui/sidebar';
import { Support } from '@/features/credits';
import { administration, translation, type Destination } from '@/features/navigation';
import { __ } from '@/lib/i18n';
import { isRtl } from '@/lib/platform';
import { href, useRoute } from '@/lib/router';

export function AppSidebar() {
  const { path } = useRoute();
  const { setOpenMobile } = useSidebar();
  // Translating a post is part of the content.
  const current = path[0] === 'translate' ? 'content' : (path[0] ?? '');

  const group = (label: string, items: Destination[]) =>
    items.length > 0 && (
      <SidebarGroup>
        <SidebarGroupLabel>{label}</SidebarGroupLabel>
        <SidebarGroupContent>
          <SidebarMenu className="gap-0.5">
            {items.map(({ path: target, label: name, icon: Icon }) => (
              <SidebarMenuItem key={target}>
                <SidebarMenuButton asChild isActive={target === current} tooltip={name}>
                  <a
                    href={href(target)}
                    aria-current={target === current ? 'page' : undefined}
                    onClick={() => setOpenMobile(false)}
                  >
                    <Icon className={target === current ? 'text-sidebar-primary' : undefined} />
                    <span>{name}</span>
                  </a>
                </SidebarMenuButton>
              </SidebarMenuItem>
            ))}
          </SidebarMenu>
        </SidebarGroupContent>
      </SidebarGroup>
    );

  return (
    <Sidebar side={isRtl ? 'right' : 'left'} collapsible="icon" className="absolute h-full" aria-label="Versolect">
      <SidebarHeader>
        <div className="flex h-8 items-center gap-2 px-1 text-lg font-semibold tracking-tight">
          <Logo className="size-6 shrink-0" />
          <span className="truncate group-data-[collapsible=icon]:hidden">Versolect</span>
        </div>
      </SidebarHeader>
      <SidebarContent>
        {group(__('Translate'), translation())}
        {group(__('Manage'), administration())}
      </SidebarContent>
      <SidebarFooter>
        <Support />
      </SidebarFooter>
    </Sidebar>
  );
}
