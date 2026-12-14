import { LanguageName } from '@/components/language-name';
import { Field, FieldDescription, FieldTitle } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { useLanguages } from '@/hooks/queries';
import { __ } from '@/lib/i18n';

interface LanguageInputsProps {
  value: Record<string, string>;
  placeholder: (code: string) => string;
  onChange: (value: Record<string, string>) => void;
  /** Names the fields for screen readers when several groups are on the page. */
  label: string;
  hint?: string;
}

/** One text field for every language but the default one. Saves on leaving a field. */
export function LanguageInputs({ value, placeholder, onChange, label, hint }: LanguageInputsProps) {
  const { data: languages = [] } = useLanguages();
  const others = languages.filter((language) => !language.isDefault);

  if (others.length === 0) {
    return <p className="text-muted-foreground">{__('Add a second language first.')}</p>;
  }

  return (
    <div className="space-y-3">
      {others.map((language) => {
        const { code, nativeName } = language;

        return (
          <Field key={code} orientation="horizontal">
            <FieldTitle className="flex-1">
              <LanguageName language={language} />
            </FieldTitle>
            <Input
              key={value[code] ?? ''}
              className="w-60"
              aria-label={`${label} – ${nativeName}`}
              placeholder={placeholder(code)}
              defaultValue={value[code] ?? ''}
              onBlur={(event) => {
                const text = event.target.value.trim();
                if (text === (value[code] ?? '')) {
                  return;
                }
                const { [code]: _previous, ...rest } = value;
                onChange(text === '' ? rest : { ...rest, [code]: text });
              }}
            />
          </Field>
        );
      })}
      {hint && <FieldDescription>{hint}</FieldDescription>}
    </div>
  );
}
