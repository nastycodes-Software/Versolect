import type { Language } from '@/lib/api';

type Named = Pick<Language, 'nativeName' | 'flag' | 'code'>;

export function LanguageName({ language }: { language: Named }) {
  return (
    <span className="inline-flex min-w-0 items-center gap-2">
      <span aria-hidden="true">{language.flag || '🌐'}</span>
      <bdi lang={language.code} className="truncate">
        {language.nativeName}
      </bdi>
    </span>
  );
}
