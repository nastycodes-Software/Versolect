import type { ReactNode } from 'react';
import { FieldLegend, FieldSet } from '@/components/ui/field';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';

interface ChoiceProps {
  label: string;
  options: { key: string; label: ReactNode }[];
  chosen: string[];
  onChange: (keys: string[]) => void;
}

/** Any number of a few options. */
export function Choice({ label, options, chosen, onChange }: ChoiceProps) {
  return (
    <FieldSet>
      <FieldLegend variant="label">{label}</FieldLegend>
      <ToggleGroup type="multiple" variant="outline" size="sm" spacing={2} className="flex-wrap" value={chosen} onValueChange={onChange}>
        {options.map(({ key, label: text }) => (
          <ToggleGroupItem key={key} value={key}>
            {text}
          </ToggleGroupItem>
        ))}
      </ToggleGroup>
    </FieldSet>
  );
}
