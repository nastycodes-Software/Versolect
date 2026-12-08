import { useId } from 'react';
import { Field, FieldContent, FieldDescription, FieldLabel } from '@/components/ui/field';
import { Switch } from '@/components/ui/switch';

interface SwitchFieldProps {
  label: string;
  description?: string;
  value: boolean;
  onChange: (value: boolean) => void;
  isDisabled?: boolean;
}

export function SwitchField({ label, description, value, onChange, isDisabled = false }: SwitchFieldProps) {
  const id = useId();

  return (
    <Field orientation="horizontal" data-disabled={isDisabled}>
      <FieldContent>
        <FieldLabel htmlFor={id}>{label}</FieldLabel>
        {description && <FieldDescription>{description}</FieldDescription>}
      </FieldContent>
      <Switch id={id} checked={value} onCheckedChange={onChange} disabled={isDisabled} />
    </Field>
  );
}
