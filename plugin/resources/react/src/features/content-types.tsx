import { useState } from 'react';
import { PencilIcon } from 'lucide-react';
import { SwitchField } from '@/components/switch-field';
import { Failure, Loading } from '@/components/states';
import { Button } from '@/components/ui/button';
import { FieldGroup, FieldLegend, FieldSet } from '@/components/ui/field';
import { LanguageInputs } from '@/features/language-inputs';
import { usePostTypes, useTaxonomies } from '@/hooks/queries';
import type { ContentType, Settings } from '@/lib/api';
import { __ } from '@/lib/i18n';

interface ContentTypesProps {
  settings: Settings;
  onChange: (patch: Partial<Settings>) => void;
}

/** Which post types and taxonomies have languages, and their addresses in each of them. */
export function ContentTypes({ settings, onChange }: ContentTypesProps) {
  const postTypes = usePostTypes();
  const taxonomies = useTaxonomies();
  const failed = [postTypes, taxonomies].find(({ isError }) => isError);

  if (failed?.error) {
    return <Failure error={failed.error} onRetry={() => void failed.refetch()} />;
  }

  const list = (title: string, kind: 'post' | 'term', types: ContentType[] | undefined) => {
    const field = kind === 'post' ? 'enabledPostTypes' : 'enabledTaxonomies';
    const enabled = settings[field];

    return (
      <FieldSet>
        <FieldLegend variant="label" className="text-muted-foreground">
          {title}
        </FieldLegend>
        {!types && <Loading rows={2} />}
        <FieldGroup className="gap-4">
          {types?.map((type) => (
            <TypeField
              key={type.slug}
              type={type}
              isEnabled={enabled.includes(type.slug)}
              slugs={settings.slugs}
              kind={kind}
              onToggle={(isOn) =>
                onChange({ [field]: isOn ? [...enabled, type.slug] : enabled.filter((name) => name !== type.slug) })
              }
              onSlugs={(key, slugs) => onChange({ slugs: { ...settings.slugs, [key]: slugs } })}
            />
          ))}
        </FieldGroup>
      </FieldSet>
    );
  };

  return (
    <div className="space-y-6">
      {list(__('Post types'), 'post', postTypes.data)}
      {list(__('Taxonomies'), 'term', taxonomies.data)}
    </div>
  );
}

interface TypeFieldProps {
  type: ContentType;
  kind: 'post' | 'term';
  isEnabled: boolean;
  slugs: Settings['slugs'];
  onToggle: (isOn: boolean) => void;
  onSlugs: (key: string, slugs: Record<string, string>) => void;
}

function TypeField({ type, kind, isEnabled, slugs, onToggle, onSlugs }: TypeFieldProps) {
  const { slug, label, base, archiveBase, isRequired } = type;
  const address = (key: string, name: string, original: string, example: string) => (
    <AddressField label={name} base={original} example={example} slugs={slugs[key] ?? {}} onSlugs={(changed) => onSlugs(key, changed)} />
  );

  return (
    <div className="space-y-2">
      <SwitchField
        label={label}
        description={isRequired ? __('Set by a plugin or theme.') : undefined}
        value={isEnabled}
        onChange={onToggle}
        isDisabled={isRequired}
      />
      {isEnabled && base && address(`${kind}:${slug}`, label, base, `/${base}/…`)}
      {isEnabled && archiveBase && address(`archive:${slug}`, __('Archive of %s', label), archiveBase, `/${archiveBase}/`)}
    </div>
  );
}

interface AddressFieldProps {
  label: string;
  base: string;
  example: string;
  slugs: Record<string, string>;
  onSlugs: (slugs: Record<string, string>) => void;
}

function AddressField({ label, base, example, slugs, onSlugs }: AddressFieldProps) {
  const [isOpen, setIsOpen] = useState(false);

  return (
    <div className="space-y-2">
      <Button
        size="xs"
        variant="ghost"
        className="-ms-2 text-muted-foreground"
        aria-expanded={isOpen}
        aria-label={__('Address of %s', label)}
        onClick={() => setIsOpen(!isOpen)}
      >
        {example} <PencilIcon />
      </Button>
      {isOpen && (
        <div className="rounded-lg border p-3">
          <LanguageInputs label={label} value={slugs} placeholder={() => base} onChange={onSlugs} />
        </div>
      )}
    </div>
  );
}
