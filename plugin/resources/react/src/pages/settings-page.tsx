import { Page } from '@/components/page';
import { Section } from '@/components/section';
import { Failure, Loading } from '@/components/states';
import { SwitchField } from '@/components/switch-field';
import { Field, FieldContent, FieldDescription, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { AiSettings } from '@/features/ai-settings';
import { ContentTypes } from '@/features/content-types';
import { DomainFields } from '@/features/domain-fields';
import { Integrations } from '@/features/integrations';
import { ResyncButton } from '@/features/resync-button';
import { SettingsTransfer } from '@/features/settings-transfer';
import { urlModes } from '@/features/url-modes';
import { useSettings, useUpdateSettings } from '@/hooks/queries';
import type { Settings, SyncField } from '@/lib/api';
import { __ } from '@/lib/i18n';
import { navigate, useRoute } from '@/lib/router';

type Change = (patch: Partial<Settings>) => void;

const syncFields = (): { value: SyncField; label: string }[] => [
  { value: 'taxonomies', label: __('Categories, tags and other terms') },
  { value: 'thumbnail', label: __('Featured image') },
  { value: 'meta', label: __('Custom fields') },
  { value: 'template', label: __('Page template') },
  { value: 'format', label: __('Post format') },
  { value: 'sticky', label: __('Sticky posts') },
  { value: 'author', label: __('Author') },
  { value: 'date', label: __('Date') },
  { value: 'parent', label: __('Parent page') },
  { value: 'order', label: __('Page order') },
  { value: 'comments', label: __('Comments and pings allowed') },
];

export default function SettingsPage() {
  const { path } = useRoute();
  const { data, error, refetch } = useSettings();
  const { mutate: change } = useUpdateSettings();

  return (
    <Page title={__('Settings')} description={__('Changes are saved at once.')} actions={<SettingsTransfer />}>
      {error ? (
        <Failure error={error} onRetry={() => void refetch()} />
      ) : !data ? (
        <Loading />
      ) : (
        <Tabs value={path[1] ?? 'addresses'} onValueChange={(tab) => navigate(`settings/${tab}`, {}, { replace: true })}>
          <TabsList className="mb-4">
            <TabsTrigger value="addresses">{__('Addresses')}</TabsTrigger>
            <TabsTrigger value="types">{__('Content types')}</TabsTrigger>
            <TabsTrigger value="sync">{__('Translations')}</TabsTrigger>
            <TabsTrigger value="ai">{__('AI')}</TabsTrigger>
            <TabsTrigger value="integrations">{__('Integrations')}</TabsTrigger>
          </TabsList>
          <TabsContent value="addresses">
            <Addresses settings={data} onChange={change} />
          </TabsContent>
          <TabsContent value="types">
            <Section title={__('Content types')} description={__('What can be translated, and its addresses in every language.')}>
              <ContentTypes settings={data} onChange={change} />
            </Section>
          </TabsContent>
          <TabsContent value="sync">
            <Translations settings={data} onChange={change} />
          </TabsContent>
          <TabsContent value="ai">
            <AiSettings settings={data} onChange={change} />
          </TabsContent>
          <TabsContent value="integrations">
            <Section
              title={__('Integrations')}
              description={__('Versolect works together with these plugins as soon as they are active. There is nothing to set up.')}
            >
              <Integrations />
            </Section>
          </TabsContent>
        </Tabs>
      )}
    </Page>
  );
}

function Addresses({ settings, onChange }: { settings: Settings; onChange: Change }) {
  return (
    <Section title={__('Addresses')} description={__('How visitors and search engines tell the languages apart.')}>
      <FieldGroup>
        <Field orientation="responsive">
          <FieldContent>
            <FieldLabel htmlFor="versolect-url-mode">{__('Language in the address')}</FieldLabel>
            <FieldDescription>{__('Links that visitors have saved can break when you change this.')}</FieldDescription>
          </FieldContent>
          <Select value={settings.urlMode} onValueChange={(urlMode: Settings['urlMode']) => onChange({ urlMode })}>
            <SelectTrigger id="versolect-url-mode" className="min-w-56">
              <SelectValue />
            </SelectTrigger>
            <SelectContent position="popper">
              {urlModes().map(({ value, label, example }) => (
                <SelectItem key={value} value={value}>
                  {label} <span className="text-muted-foreground">{example}</span>
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </Field>
        {settings.urlMode === 'domain' && (
          <DomainFields value={settings.domainMap} onChange={(domainMap) => onChange({ domainMap })} />
        )}
        <SwitchField
          label={__('Hide the default language in addresses')}
          value={settings.hideDefaultPrefix}
          onChange={(hideDefaultPrefix) => onChange({ hideDefaultPrefix })}
        />
        <SwitchField
          label={__('Detect the language of the browser')}
          description={__('Leads new visitors of the home page to their language.')}
          value={settings.detectBrowserLanguage}
          onChange={(detectBrowserLanguage) => onChange({ detectBrowserLanguage })}
        />
      </FieldGroup>
    </Section>
  );
}

function Translations({ settings, onChange }: { settings: Settings; onChange: Change }) {
  return (
    <div className="space-y-4">
      <Section title={__('New translations')}>
        <SwitchField
          label={__('Start with a copy of the text')}
          description={__('Otherwise new translations are empty.')}
          value={settings.copyContent}
          onChange={(copyContent) => onChange({ copyContent })}
        />
      </Section>
      <Section
        title={__('Keep identical in all translations')}
        description={__('A change in one language appears in the others at once.')}
      >
        <FieldGroup className="gap-4">
          {syncFields().map(({ value, label }) => (
            <SwitchField
              key={value}
              label={label}
              value={settings.sync.includes(value)}
              onChange={(isOn) =>
                onChange({ sync: isOn ? [...settings.sync, value] : settings.sync.filter((field) => field !== value) })
              }
            />
          ))}
          {settings.sync.length > 0 && <ResyncButton />}
        </FieldGroup>
      </Section>
    </div>
  );
}
