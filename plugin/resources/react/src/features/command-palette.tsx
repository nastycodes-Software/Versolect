import { useDeferredValue, useState } from 'react';
import { CircleDashedIcon, FileTextIcon, MonitorIcon, MoonIcon, PlusIcon, SunIcon } from 'lucide-react';
import {
  Command,
  CommandDialog,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
  CommandShortcut,
} from '@/components/ui/command';
import { administration, translation } from '@/features/navigation';
import { useContent, useLanguages } from '@/hooks/queries';
import { config } from '@/lib/config';
import { __ } from '@/lib/i18n';
import { navigate } from '@/lib/router';
import { setTheme } from '@/lib/theme';

interface CommandPaletteProps {
  isOpen: boolean;
  onOpenChange: (isOpen: boolean) => void;
}

export function CommandPalette({ isOpen, onOpenChange }: CommandPaletteProps) {
  const [query, setQuery] = useState('');
  const search = useDeferredValue(query.trim());
  const { data: languages = [] } = useLanguages();
  const others = languages.filter(({ isDefault }) => !isDefault);
  const isSearching = isOpen && search.length > 1 && others.length > 0;
  const { data } = useContent({ objectType: 'post', search, page: 1 }, isSearching);

  const run = (action: () => void) => () => {
    onOpenChange(false);
    setQuery('');
    action();
  };

  return (
    <CommandDialog
      open={isOpen}
      onOpenChange={onOpenChange}
      title={__('Search')}
      description={__('Find content, pages and actions')}
      className="sm:max-w-lg"
    >
      <Command>
        <CommandInput value={query} onValueChange={setQuery} placeholder={__('Find content, pages and actions')} />
        <CommandList>
          <CommandEmpty>{__('Nothing found.')}</CommandEmpty>
          {isSearching && data && data.items.length > 0 && (
            <CommandGroup heading={__('Translate')}>
              {data.items.slice(0, 6).map(({ objectId, title, language, translations }) => {
                const target =
                  languages.find(({ code }) => code !== language && !translations[code]) ??
                  languages.find(({ code }) => code !== language);

                return (
                  target && (
                    <CommandItem
                      key={objectId}
                      // The server has already searched.
                      value={`${query} ${title} ${objectId}`}
                      onSelect={run(() => navigate(`translate/post/${objectId}/${target.code}`))}
                    >
                      <FileTextIcon />
                      <span className="truncate">{title || `#${objectId}`}</span>
                      <CommandShortcut className="tracking-normal">{target.nativeName}</CommandShortcut>
                    </CommandItem>
                  )
                );
              })}
            </CommandGroup>
          )}
          <CommandGroup heading={__('Go to')}>
            {[...translation(), ...administration()].map(({ path, label, icon: Icon }) => (
              <CommandItem key={path} onSelect={run(() => navigate(path))}>
                <Icon /> {label}
              </CommandItem>
            ))}
            {others.map(({ code, nativeName }) => (
              <CommandItem key={code} onSelect={run(() => navigate('content', { missing: code }))}>
                <CircleDashedIcon /> {__('Not translated: %s', nativeName)}
              </CommandItem>
            ))}
          </CommandGroup>
          <CommandGroup heading={__('Actions')}>
            {config().canManage && (
              <CommandItem onSelect={run(() => navigate('languages', { add: 1 }))}>
                <PlusIcon /> {__('Add language')}
              </CommandItem>
            )}
            <CommandItem onSelect={run(() => setTheme('light'))}>
              <SunIcon /> {__('Appearance: light')}
            </CommandItem>
            <CommandItem onSelect={run(() => setTheme('dark'))}>
              <MoonIcon /> {__('Appearance: dark')}
            </CommandItem>
            <CommandItem onSelect={run(() => setTheme('system'))}>
              <MonitorIcon /> {__('Appearance: system')}
            </CommandItem>
          </CommandGroup>
        </CommandList>
      </Command>
    </CommandDialog>
  );
}
