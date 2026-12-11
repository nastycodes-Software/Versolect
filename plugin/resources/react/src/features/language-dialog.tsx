import { useDeferredValue, useState, type FormEvent } from 'react';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { Failure, Loading } from '@/components/states';
import { SwitchField } from '@/components/switch-field';
import { Button } from '@/components/ui/button';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { Field, FieldDescription, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { FormatField } from '@/features/format-field';
import { LanguagePicker } from '@/features/language-picker';
import { useCatalog, useCreateLanguage, useInstallPack, useLanguages, useUpdateLanguage } from '@/hooks/queries';
import { api, type Language } from '@/lib/api';
import { __ } from '@/lib/i18n';

type Values = Pick<Language, 'code' | 'locale' | 'nativeName' | 'englishName' | 'isRtl' | 'isEnabled' | 'dateFormat' | 'timeFormat'> & { flag: string };

const EMPTY: Values = {
  code: '',
  locale: '',
  nativeName: '',
  englishName: '',
  flag: '',
  isRtl: false,
  isEnabled: true,
  dateFormat: '',
  timeFormat: '',
};

interface LanguageDialogProps {
  /** Null to add one. */
  language: Language | null;
  onClose: () => void;
}

export function LanguageDialog({ language, onClose }: LanguageDialogProps) {
  const [isCustom, setIsCustom] = useState(false);
  const isForm = language !== null || isCustom;

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>{language ? language.nativeName : __('Add language')}</DialogTitle>
          <DialogDescription>
            {language
              ? __('Its name and flag appear in the language switcher.')
              : isCustom
                ? __('For a language that WordPress does not know.')
                : __('WordPress itself is installed in this language too.')}
          </DialogDescription>
        </DialogHeader>
        {isForm ? (
          <Form language={language} onClose={onClose} />
        ) : (
          <Add onClose={onClose} onCustom={() => setIsCustom(true)} />
        )}
      </DialogContent>
    </Dialog>
  );
}

function Add({ onClose, onCustom }: { onClose: () => void; onCustom: () => void }) {
  const { data, error, refetch } = useCatalog();
  const { data: languages = [] } = useLanguages();
  const create = useCreateLanguage();
  const install = useInstallPack();
  const used = new Set(languages.flatMap(({ code, locale }) => [code, locale]));

  if (error) {
    return <Failure error={error} onRetry={() => void refetch()} />;
  }

  return (
    <>
      {data ? (
        <LanguagePicker
          hasFocus
          className={create.isPending ? 'pointer-events-none opacity-50' : undefined}
          languages={data.languages.filter(({ code, locale }) => !used.has(code) && !used.has(locale))}
          onPick={({ hasPack, ...language }) =>
            create.mutate(
              { ...language, isEnabled: true, order: languages.length },
              {
                onSuccess: ({ code }) => {
                  if (!hasPack && data.canInstall) {
                    install.mutate(code);
                  }
                  onClose();
                },
              }
            )
          }
        />
      ) : (
        <Loading rows={4} />
      )}
      <DialogFooter>
        <Button variant="ghost" onClick={onCustom}>
          {__('Enter it by hand')}
        </Button>
      </DialogFooter>
    </>
  );
}

function Form({ language, onClose }: LanguageDialogProps) {
  const { data: languages = [] } = useLanguages();
  const create = useCreateLanguage();
  const update = useUpdateLanguage();
  const [values, setValues] = useState<Values>(() => (language ? { ...language, flag: language.flag ?? '' } : EMPTY));
  const date = useDeferredValue(values.dateFormat);
  const time = useDeferredValue(values.timeFormat);
  // The default language uses the formats of the site, unless it once had other ones.
  const hasFormats = language !== null && (!language.isDefault || !!language.dateFormat || !!language.timeFormat);
  const { data: formats } = useQuery({
    queryKey: ['formats', language?.code, date, time],
    queryFn: () => api.dateFormats(language?.code ?? '', date, time),
    placeholderData: keepPreviousData,
    enabled: hasFormats,
  });
  const isPending = create.isPending || update.isPending;
  const set = (changes: Partial<Values>) => setValues((current) => ({ ...current, ...changes }));

  const submit = (event: FormEvent) => {
    event.preventDefault();
    const { code, locale, nativeName, englishName, flag, isRtl, isEnabled } = values;
    const data = { code, locale, nativeName, englishName: englishName || nativeName, flag: flag || null, isRtl, isEnabled };

    if (language) {
      const { dateFormat, timeFormat } = values;
      update.mutate(hasFormats ? { ...data, dateFormat, timeFormat } : data, { onSuccess: onClose });
    } else {
      create.mutate({ ...data, order: languages.length }, { onSuccess: onClose });
    }
  };

  const text = (
    name: 'code' | 'locale' | 'nativeName' | 'englishName' | 'flag',
    label: string,
    props: React.ComponentProps<typeof Input> = {},
    hint?: string
  ) => (
    <Field>
      <FieldLabel htmlFor={`versolect-language-${name}`}>{label}</FieldLabel>
      <Input
        id={`versolect-language-${name}`}
        value={values[name]}
        onChange={(event) => set({ [name]: event.target.value })}
        {...props}
      />
      {hint && <FieldDescription className="text-xs">{hint}</FieldDescription>}
    </Field>
  );

  return (
    <form onSubmit={submit} className="space-y-5">
      <FieldGroup>
        <div className="grid grid-cols-2 gap-4">
          {text('nativeName', __('Name'), { required: true, maxLength: 100, placeholder: 'Deutsch' })}
          {text('englishName', __('English name'), { maxLength: 100, placeholder: 'German' })}
          {text(
            'code',
            __('Code'),
            { required: true, disabled: language !== null, maxLength: 20, pattern: '[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})*', placeholder: 'de' },
            language ? __('Cannot be changed.') : __('Appears in addresses.')
          )}
          {text('locale', __('Locale'), { required: true, maxLength: 20, pattern: '[a-z]{2,3}(_[A-Za-z0-9]{2,12})*', placeholder: 'de_DE' })}
          {text('flag', __('Flag'), { maxLength: 255, placeholder: '🇩🇪' })}
        </div>
        {formats && (
          <div className="grid grid-cols-2 items-start gap-4">
            <FormatField
              id="versolect-language-date"
              label={__('Date')}
              value={values.dateFormat}
              choices={formats.dateFormat}
              onChange={(dateFormat) => set({ dateFormat })}
            />
            <FormatField
              id="versolect-language-time"
              label={__('Time')}
              value={values.timeFormat}
              choices={formats.timeFormat}
              onChange={(timeFormat) => set({ timeFormat })}
            />
          </div>
        )}
        <SwitchField label={__('Written from right to left')} value={values.isRtl} onChange={(isRtl) => set({ isRtl })} />
        <SwitchField
          label={__('Visible for visitors')}
          description={language?.isDefault ? __('The default language is always visible.') : __('Turn it off until the translations are ready.')}
          value={values.isEnabled}
          isDisabled={language?.isDefault}
          onChange={(isEnabled) => set({ isEnabled })}
        />
      </FieldGroup>
      <DialogFooter>
        <Button type="button" variant="outline" onClick={onClose}>
          {__('Cancel')}
        </Button>
        <Button type="submit" disabled={isPending}>
          {isPending && <Spinner />} {__('Save')}
        </Button>
      </DialogFooter>
    </form>
  );
}
