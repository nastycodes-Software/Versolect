import { useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { ArrowRightIcon, XIcon } from 'lucide-react';
import { toast } from 'sonner';
import { Choice } from '@/components/choice';
import { Logo } from '@/components/logo';
import { Failure, Loading } from '@/components/states';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import {
  Field,
  FieldContent,
  FieldDescription,
  FieldGroup,
  FieldLabel,
  FieldLegend,
  FieldSet,
  FieldTitle,
} from '@/components/ui/field';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Spinner } from '@/components/ui/spinner';
import { LanguagePicker } from '@/features/language-picker';
import { urlModes } from '@/features/url-modes';
import { useCatalog, usePostTypes } from '@/hooks/queries';
import { api, type Catalog, type Settings } from '@/lib/api';
import { __ } from '@/lib/i18n';
import { navigate } from '@/lib/router';

/** Shown as long as the site has no language. */
export default function SetupPage() {
  const { data, error, refetch } = useCatalog();

  return (
    <div className="mx-auto w-full max-w-xl px-4 py-10">
      <header className="mb-6 space-y-2 text-center">
        <Logo className="mx-auto size-12" />
        <h1 className="text-2xl font-semibold tracking-tight">{__('Welcome to Versolect')}</h1>
        <p className="text-muted-foreground">{__('Choose the languages of this site. You can change everything later.')}</p>
      </header>
      {error ? <Failure error={error} onRetry={() => void refetch()} /> : data ? <Wizard catalog={data} /> : <Loading />}
    </div>
  );
}

function Wizard({ catalog }: { catalog: Catalog }) {
  const client = useQueryClient();
  const { data: postTypes } = usePostTypes();
  const [locales, setLocales] = useState<string[]>(() => [
    catalog.languages.some(({ locale }) => locale === catalog.locale) ? catalog.locale : 'en_US',
  ]);
  const [urlMode, setUrlMode] = useState<Settings['urlMode']>('prefix');
  const [types, setTypes] = useState(['post', 'page']);
  const [progress, setProgress] = useState('');
  const chosen = locales.flatMap((locale) => catalog.languages.find((language) => language.locale === locale) ?? []);

  const run = useMutation({
    mutationFn: async () => {
      setProgress(__('Creating languages…'));
      const { languages } = await api.setup({ locales, urlMode, postTypes: types });
      const failed: string[] = [];

      // One after another: each of them is a download.
      for (const [index, { hasPack, nativeName }] of chosen.entries()) {
        if (!hasPack && catalog.canInstall) {
          setProgress(__('Installing WordPress in %s…', nativeName));
          await api.installPack(languages[index]).catch(() => failed.push(nativeName));
        }
      }

      return failed;
    },
    onSuccess: (failed) => {
      if (failed.length > 0) {
        toast.warning(__('Language packs could not be installed: %s', failed.join(', ')));
      } else {
        toast.success(__('Your site is ready to be translated.'));
      }
      navigate('');
      return client.invalidateQueries();
    },
    onSettled: () => setProgress(''),
  });

  return (
    <Card>
      <CardHeader>
        <CardTitle>{__('Languages')}</CardTitle>
        <CardDescription>{__('The first one is the default language. Existing content belongs to it.')}</CardDescription>
      </CardHeader>
      <CardContent>
        <FieldGroup>
          <Field>
            <div className="flex flex-wrap gap-2">
              {chosen.map(({ locale, nativeName, flag }, index) => (
                <Badge key={locale} variant={index === 0 ? 'default' : 'secondary'} className="h-7 gap-1.5 pe-1 ps-2.5">
                  <span aria-hidden="true">{flag || '🌐'}</span>
                  <bdi>{nativeName}</bdi>
                  {index === 0 ? (
                    <span className="pe-1.5 opacity-70">{__('Default')}</span>
                  ) : (
                    <button
                      type="button"
                      className="rounded-full p-0.5 hover:bg-foreground/10"
                      aria-label={__('Remove %s', nativeName)}
                      onClick={() => setLocales(locales.filter((one) => one !== locale))}
                    >
                      <XIcon className="size-3" />
                    </button>
                  )}
                  {index > 0 && (
                    <button
                      type="button"
                      className="rounded-full px-1.5 text-muted-foreground hover:bg-foreground/10 hover:text-foreground"
                      onClick={() => setLocales([locale, ...locales.filter((one) => one !== locale)])}
                    >
                      {__('Make default')}
                    </button>
                  )}
                </Badge>
              ))}
            </div>
            <LanguagePicker
              languages={catalog.languages}
              chosen={locales}
              onPick={({ locale }) =>
                setLocales(
                  !locales.includes(locale)
                    ? [...locales, locale]
                    : locales.length > 1
                      ? locales.filter((one) => one !== locale)
                      : locales
                )
              }
            />
          </Field>

          <FieldSet>
            <FieldLegend variant="label">{__('Language in the address')}</FieldLegend>
            <RadioGroup value={urlMode} onValueChange={(value) => setUrlMode(value as Settings['urlMode'])} className="sm:grid-cols-2">
              {urlModes().map(({ value, label, example }) => (
                <FieldLabel key={value} htmlFor={`versolect-setup-${value}`}>
                  <Field orientation="horizontal">
                    <FieldContent>
                      <FieldTitle>{label}</FieldTitle>
                      <FieldDescription id={`versolect-setup-${value}-example`} className="text-xs">
                        {example}
                      </FieldDescription>
                    </FieldContent>
                    <RadioGroupItem
                      id={`versolect-setup-${value}`}
                      value={value}
                      aria-label={label}
                      aria-describedby={`versolect-setup-${value}-example`}
                    />
                  </Field>
                </FieldLabel>
              ))}
            </RadioGroup>
          </FieldSet>

          {postTypes && (
            <Choice
              label={__('What can be translated')}
              options={postTypes.map(({ slug, label }) => ({ key: slug, label }))}
              chosen={types}
              onChange={setTypes}
            />
          )}
        </FieldGroup>
      </CardContent>
      <CardFooter className="justify-between gap-4">
        <p className="text-xs text-muted-foreground" role="status">
          {progress}
        </p>
        <Button disabled={run.isPending || types.length === 0} onClick={() => run.mutate()}>
          {run.isPending ? <Spinner /> : null} {__('Finish')} <ArrowRightIcon className="rtl:rotate-180" />
        </Button>
      </CardFooter>
    </Card>
  );
}
