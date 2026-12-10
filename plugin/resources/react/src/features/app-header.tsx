import { useEffect, useState } from 'react';
import { MonitorIcon, MoonIcon, SearchIcon, SunIcon } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuRadioGroup,
  DropdownMenuRadioItem,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Kbd } from '@/components/ui/kbd';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { CommandPalette } from '@/features/command-palette';
import { JobStatus } from '@/features/job-status';
import { __ } from '@/lib/i18n';
import { isMac } from '@/lib/platform';
import { setTheme, useTheme, type Theme } from '@/lib/theme';

export function AppHeader() {
  const { theme } = useTheme();
  const [isSearching, setIsSearching] = useState(false);

  useEffect(() => {
    const open = (event: KeyboardEvent) => {
      if (event.key.toLowerCase() === 'k' && (event.metaKey || event.ctrlKey) && !event.shiftKey && !event.altKey) {
        // WordPress opens a palette of its own with the same keys.
        event.preventDefault();
        event.stopImmediatePropagation();
        setIsSearching((isOpen) => !isOpen);
      }
    };
    window.addEventListener('keydown', open, { capture: true });
    return () => window.removeEventListener('keydown', open, { capture: true });
  }, []);

  return (
    <header className="flex h-12 shrink-0 items-center gap-2 border-b px-3">
      <SidebarTrigger aria-label={__('Toggle navigation')} />
      <Button
        variant="outline"
        size="sm"
        className="ms-auto w-full min-w-0 max-w-64 shrink justify-start text-muted-foreground"
        onClick={() => setIsSearching(true)}
      >
        <SearchIcon />
        <span className="flex-1 text-start">{__('Search')}</span>
        <Kbd>{isMac ? '⌘K' : 'Ctrl K'}</Kbd>
      </Button>
      <div className="flex items-center gap-1">
        <JobStatus />
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <Button size="icon-sm" variant="ghost" aria-label={__('Appearance')}>
              <SunIcon className="dark:hidden" />
              <MoonIcon className="hidden dark:block" />
            </Button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="end">
            <DropdownMenuRadioGroup value={theme} onValueChange={(value) => setTheme(value as Theme)}>
              <DropdownMenuRadioItem value="system">
                <MonitorIcon /> {__('System')}
              </DropdownMenuRadioItem>
              <DropdownMenuRadioItem value="light">
                <SunIcon /> {__('Light')}
              </DropdownMenuRadioItem>
              <DropdownMenuRadioItem value="dark">
                <MoonIcon /> {__('Dark')}
              </DropdownMenuRadioItem>
            </DropdownMenuRadioGroup>
          </DropdownMenuContent>
        </DropdownMenu>
      </div>
      <CommandPalette isOpen={isSearching} onOpenChange={setIsSearching} />
    </header>
  );
}
