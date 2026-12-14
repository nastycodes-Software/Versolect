import { LanguageInputs } from '@/features/language-inputs';
import { __ } from '@/lib/i18n';

interface DomainFieldsProps {
  value: Record<string, string>;
  onChange: (value: Record<string, string>) => void;
}

/** One host per language; the default language stays on the site's own domain. */
export function DomainFields({ value, onChange }: DomainFieldsProps) {
  return (
    <LanguageInputs
      label={__('Domain')}
      value={value}
      placeholder={(code) => `example.${code}`}
      onChange={onChange}
      hint={__('Each domain must point to this WordPress installation. A language without a domain uses ?lang= on the main domain.')}
    />
  );
}
