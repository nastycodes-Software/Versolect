import { useState } from 'react';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import type { DateFormat } from '@/lib/api';
import { __ } from '@/lib/i18n';

const SITE = 'site';
const CUSTOM = 'custom';

interface FormatFieldProps {
  id: string;
  label: string;
  /** Empty: like the site. */
  value: string;
  /** The first one is that of the site. The one that was typed in is among them. */
  choices: DateFormat[];
  onChange: (format: string) => void;
}

/** Shows dates and times as visitors see them. Only who wants to has to know "F j, Y". */
export function FormatField({ id, label, value, choices, onChange }: FormatFieldProps) {
  const [isCustom, setIsCustom] = useState(false);
  const [presets] = useState(choices);
  const preview = choices.find(({ format }) => format === value)?.preview;

  return (
    <Field>
      <FieldLabel htmlFor={id}>{label}</FieldLabel>
      <Select
        value={isCustom ? CUSTOM : value || SITE}
        onValueChange={(chosen) => {
          setIsCustom(chosen === CUSTOM);
          if (chosen !== CUSTOM) {
            onChange(chosen === SITE ? '' : chosen);
          }
        }}
      >
        <SelectTrigger id={id} className="w-full">
          <SelectValue />
        </SelectTrigger>
        <SelectContent position="popper">
          {presets.map(({ format, preview: example }) => (
            <SelectItem key={format} value={format || SITE}>
              {format === '' ? __('%s (like the site)', example) : example}
            </SelectItem>
          ))}
          <SelectItem value={CUSTOM}>{__('Other format')}</SelectItem>
        </SelectContent>
      </Select>
      {isCustom && (
        <>
          <Input
            aria-label={`${label}: ${__('Other format')}`}
            value={value}
            maxLength={100}
            placeholder="j. F Y"
            className="font-mono"
            onChange={(event) => onChange(event.target.value)}
          />
          <p className="min-h-4 text-xs text-muted-foreground" role="status">
            {value.trim() === '' ? '' : preview}
          </p>
        </>
      )}
    </Field>
  );
}
