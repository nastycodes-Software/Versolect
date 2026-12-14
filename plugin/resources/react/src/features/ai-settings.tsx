import { useState } from 'react';
import { ExternalLinkIcon, SparklesIcon } from 'lucide-react';
import { LanguageName } from '@/components/language-name';
import { Section } from '@/components/section';
import { Failure, Loading } from '@/components/states';
import { SwitchField } from '@/components/switch-field';
import { Alert, AlertAction, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Field, FieldContent, FieldDescription, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { Glossary } from '@/features/glossary';
import { useAi, useGuidance, useLanguages, useUpdateGuidance } from '@/hooks/queries';
import type { AiState, Guidance, Settings } from '@/lib/api';
import { __ } from '@/lib/i18n';

const AUTOMATIC = 'auto';
const MAX_TONE = 1000;

interface AiSettingsProps {
  settings: Settings;
  onChange: (patch: Partial<Settings>) => void;
}

/** The connection belongs to WordPress. Here is only what matters for translations. */
export function AiSettings({ settings, onChange }: AiSettingsProps) {
  const { data: ai, error, refetch } = useAi();

  return (
    <div className="space-y-4">
      <Section
        title={__('Translate with AI')}
        description={__('Suggests texts while you translate, and writes drafts. Nothing is published before a person has seen it.')}
      >
        {error ? (
          <Failure error={error} onRetry={() => void refetch()} />
        ) : !ai ? (
          <Loading rows={2} />
        ) : (
          <FieldGroup>
            <Connection ai={ai} />
            <SwitchField
              label={__('Allow translation with AI')}
              description={__('Texts that are translated this way are sent to the connected provider. It may charge for them.')}
              value={settings.aiTranslation}
              onChange={(aiTranslation) => onChange({ aiTranslation })}
              isDisabled={ai.state !== 'ready' && !settings.aiTranslation}
            />
            {ai.providers.length > 1 && (
              <Field orientation="responsive">
                <FieldContent>
                  <FieldLabel htmlFor="versolect-ai-provider">{__('Provider')}</FieldLabel>
                </FieldContent>
                <Select
                  value={settings.aiProvider || AUTOMATIC}
                  onValueChange={(id) => onChange({ aiProvider: id === AUTOMATIC ? '' : id })}
                >
                  <SelectTrigger id="versolect-ai-provider" className="min-w-56">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent position="popper">
                    <SelectItem value={AUTOMATIC}>{__('WordPress decides')}</SelectItem>
                    {ai.providers.map(({ id, name, isConnected }) => (
                      <SelectItem key={id} value={id} disabled={!isConnected}>
                        {name}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </Field>
            )}
          </FieldGroup>
        )}
      </Section>
      {settings.aiTranslation && <Rules />}
    </div>
  );
}

function Connection({ ai }: { ai: AiState }) {
  if (ai.state === 'ready') {
    return (
      <div className="flex flex-wrap items-center gap-2 text-sm">
        {ai.providers
          .filter(({ isConnected }) => isConnected)
          .map(({ id, name }) => (
            <Badge key={id} variant="secondary">
              {name}
            </Badge>
          ))}
        <span className="text-muted-foreground">{__('Connected through WordPress')}</span>
        <Button size="sm" variant="ghost" className="ms-auto" asChild>
          <a href={ai.connectorsUrl}>
            {__('Connectors')} <ExternalLinkIcon />
          </a>
        </Button>
      </div>
    );
  }

  const [title, text] = {
    unsupported: [
      __('This needs WordPress 7.0 or later'),
      __('Since then WordPress itself connects to providers of AI. Everything else in Versolect works without it.'),
    ],
    disabled: [__('AI is turned off on this site'), __('The configuration of the site or its host does not allow it.')],
    unconnected: [
      __('No AI is connected yet'),
      __('Connect a provider in WordPress under Settings > Connectors. Versolect uses this connection and stores no keys.'),
    ],
  }[ai.state];

  return (
    <Alert>
      <SparklesIcon />
      <AlertTitle>{title}</AlertTitle>
      <AlertDescription>{text}</AlertDescription>
      {ai.state === 'unconnected' && (
        <AlertAction>
          <Button size="sm" variant="outline" asChild>
            <a href={ai.connectorsUrl}>{__('Connect')}</a>
          </Button>
        </AlertAction>
      )}
    </Alert>
  );
}

function Rules() {
  const { data, error, refetch } = useGuidance();
  const { mutate: save } = useUpdateGuidance();

  if (error) {
    return <Failure error={error} onRetry={() => void refetch()} />;
  }

  if (!data) {
    return <Loading rows={3} />;
  }

  return (
    <>
      <Tone guidance={data} onSave={save} />
      <Section title={__('Glossary')} description={__('Terms that are always translated the same way, or never.')}>
        <Glossary terms={data.glossary} onSave={(glossary) => save({ glossary })} />
      </Section>
    </>
  );
}

function Tone({ guidance, onSave }: { guidance: Guidance; onSave: (patch: Partial<Guidance>) => void }) {
  const { data: languages = [] } = useLanguages();

  return (
    <Section title={__('Tone of voice')} description={__('Describe in your own words how the translations should sound.')}>
      <FieldGroup>
        <ToneField
          id="versolect-tone"
          label={__('For all languages')}
          placeholder={__('For example: Friendly and clear, short sentences. Our readers are craftspeople.')}
          value={guidance.tone}
          onSave={(tone) => onSave({ tone })}
        />
        {languages.map((language) => (
          <ToneField
            key={language.code}
            id={`versolect-tone-${language.code}`}
            label={<LanguageName language={language} />}
            placeholder={__('For example: informal address, no foreign words')}
            value={guidance.tones[language.code] ?? ''}
            onSave={(tone) => onSave({ tones: { ...guidance.tones, [language.code]: tone } })}
          />
        ))}
      </FieldGroup>
    </Section>
  );
}

interface ToneFieldProps {
  id: string;
  label: React.ReactNode;
  placeholder: string;
  value: string;
  onSave: (text: string) => void;
}

function ToneField({ id, label, placeholder, value, onSave }: ToneFieldProps) {
  const [text, setText] = useState(value);

  return (
    <Field>
      <FieldLabel htmlFor={id}>{label}</FieldLabel>
      <Textarea
        id={id}
        rows={1}
        maxLength={MAX_TONE}
        value={text}
        placeholder={placeholder}
        onChange={(event) => setText(event.target.value)}
        onBlur={() => text.trim() !== value && onSave(text.trim())}
      />
      {text.length > MAX_TONE * 0.9 && <FieldDescription>{__('%1$s of %2$s characters', text.length, MAX_TONE)}</FieldDescription>}
    </Field>
  );
}
