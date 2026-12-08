import { LanguageName } from '@/components/language-name';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import type { Language } from '@/lib/api';
import { __ } from '@/lib/i18n';

interface LanguageSelectProps {
  languages: Language[];
  value: string;
  onChange: (code: string) => void;
  label?: string;
}

export function LanguageSelect({ languages, value, onChange, label = __('Language') }: LanguageSelectProps) {
  return (
    <Select value={value} onValueChange={onChange}>
      <SelectTrigger className="min-w-40" aria-label={label}>
        <SelectValue />
      </SelectTrigger>
      <SelectContent position="popper">
        {languages.map((language) => (
          <SelectItem key={language.code} value={language.code}>
            <LanguageName language={language} />
          </SelectItem>
        ))}
      </SelectContent>
    </Select>
  );
}
