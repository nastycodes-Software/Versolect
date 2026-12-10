import { Command, CommandEmpty, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import type { CatalogLanguage } from '@/lib/api';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';

interface LanguagePickerProps {
  languages: CatalogLanguage[];
  chosen?: string[];
  onPick: (language: CatalogLanguage) => void;
  className?: string;
  hasFocus?: boolean;
}

/** Searchable list of all languages WordPress knows. */
export function LanguagePicker({ languages, chosen = [], onPick, className, hasFocus }: LanguagePickerProps) {
  return (
    <Command className={cn('h-auto border', className)}>
      <CommandInput autoFocus={hasFocus} placeholder={__('Search languages')} />
      <CommandList className="mt-1 max-h-64">
        <CommandEmpty>{__('No language found.')}</CommandEmpty>
        {languages.map((language) => {
          const { locale, englishName, nativeName, flag } = language;

          return (
            <CommandItem
              key={locale}
              value={`${englishName} ${nativeName} ${locale}`}
              data-checked={chosen.includes(locale)}
              onSelect={() => onPick(language)}
            >
              <span aria-hidden="true">{flag || '🌐'}</span>
              <span className="truncate">{englishName}</span>
              <bdi className="truncate text-muted-foreground">{nativeName}</bdi>
              {chosen.includes(locale) && <span className="sr-only">{__('Chosen')}</span>}
            </CommandItem>
          );
        })}
      </CommandList>
    </Command>
  );
}
