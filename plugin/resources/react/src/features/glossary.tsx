import { useState } from 'react';
import { BookAIcon, PencilIcon, PlusIcon, Trash2Icon } from 'lucide-react';
import { LanguageName } from '@/components/language-name';
import { SearchField } from '@/components/search-field';
import { Nothing } from '@/components/states';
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
import { Field, FieldError, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useLanguages } from '@/hooks/queries';
import type { Language, Term } from '@/lib/api';
import { __ } from '@/lib/i18n';

const MAX_TERM = 200;
/** From here on it is quicker to search than to look. */
const SEARCHABLE = 10;

interface GlossaryProps {
  terms: Term[];
  onSave: (terms: Term[]) => void;
}

export function Glossary({ terms, onSave }: GlossaryProps) {
  const { data: languages = [] } = useLanguages();
  const [edited, setEdited] = useState<Term | 'new' | null>(null);
  const [query, setQuery] = useState('');
  const others = languages.filter(({ isDefault }) => !isDefault);
  const search = query.trim().toLowerCase();
  const shown = terms.filter(({ term, translations, note }) =>
    [term, note, ...Object.values(translations)].some((text) => text.toLowerCase().includes(search))
  );

  const add = (
    <Button size="sm" variant="outline" onClick={() => setEdited('new')}>
      <PlusIcon /> {__('Add term')}
    </Button>
  );

  return (
    <div className="space-y-3">
      {terms.length === 0 ? (
        <Nothing icon={BookAIcon} title={__('No terms yet')} description={__('For example names of products, or words of your trade.')}>
          {add}
        </Nothing>
      ) : (
        <>
          <div className="flex flex-wrap items-center gap-2">
            {terms.length > SEARCHABLE && <SearchField label={__('Search terms')} value={query} onChange={setQuery} />}
            <div className="ms-auto">{add}</div>
          </div>
          <div className="max-h-96 overflow-auto rounded-lg border">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>{__('Term')}</TableHead>
                  {others.map((language) => (
                    <TableHead key={language.code}>
                      <LanguageName language={language} />
                    </TableHead>
                  ))}
                  <TableHead className="w-20" />
                </TableRow>
              </TableHeader>
              <TableBody>
                {shown.map((entry) => (
                  <TableRow key={entry.term}>
                    <TableCell>
                      <div className="font-medium">{entry.term}</div>
                      {entry.note && <div className="text-xs text-muted-foreground">{entry.note}</div>}
                    </TableCell>
                    {Object.keys(entry.translations).length === 0 ? (
                      <TableCell colSpan={others.length} className="text-muted-foreground">
                        {__('Is never translated')}
                      </TableCell>
                    ) : (
                      others.map(({ code, isRtl }) => (
                        <TableCell key={code} lang={code} dir={isRtl ? 'rtl' : 'ltr'}>
                          {entry.translations[code] ?? <span className="text-muted-foreground">–</span>}
                        </TableCell>
                      ))
                    )}
                    <TableCell className="text-end whitespace-nowrap">
                      <Button size="icon-sm" variant="ghost" aria-label={__('Edit %s', entry.term)} onClick={() => setEdited(entry)}>
                        <PencilIcon />
                      </Button>
                      <Button
                        size="icon-sm"
                        variant="ghost"
                        aria-label={__('Remove %s', entry.term)}
                        onClick={() => onSave(terms.filter((each) => each !== entry))}
                      >
                        <Trash2Icon />
                      </Button>
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>
        </>
      )}
      {edited && (
        <TermDialog
          entry={edited === 'new' ? null : edited}
          languages={languages}
          taken={terms.filter((each) => each !== edited).map(({ term }) => term)}
          onClose={() => setEdited(null)}
          onSave={(entry) => {
            onSave(edited === 'new' ? [...terms, entry] : terms.map((each) => (each === edited ? entry : each)));
            setEdited(null);
          }}
        />
      )}
    </div>
  );
}

interface TermDialogProps {
  entry: Term | null;
  languages: Language[];
  taken: string[];
  onClose: () => void;
  onSave: (entry: Term) => void;
}

function TermDialog({ entry, languages, taken, onClose, onSave }: TermDialogProps) {
  const [term, setTerm] = useState(entry?.term ?? '');
  const [translations, setTranslations] = useState(entry?.translations ?? {});
  const [note, setNote] = useState(entry?.note ?? '');
  const [isName, setIsName] = useState(entry !== null && Object.keys(entry.translations).length === 0);
  const original = languages.find(({ isDefault }) => isDefault);
  const isTaken = taken.includes(term.trim());
  const filled = Object.fromEntries(Object.entries(translations).filter(([, text]) => text.trim() !== ''));
  const isReady = term.trim() !== '' && !isTaken && (isName || Object.keys(filled).length > 0);

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent className="sm:max-w-md">
        <form
          className="contents"
          onSubmit={(event) => {
            event.preventDefault();
            if (isReady) {
              onSave({ term: term.trim(), translations: isName ? {} : filled, note: note.trim() });
            }
          }}
        >
          <DialogHeader>
            <DialogTitle>{entry ? __('Edit term') : __('Add term')}</DialogTitle>
            <DialogDescription>{__('Languages that you leave empty have no rule.')}</DialogDescription>
          </DialogHeader>
          <FieldGroup className="gap-4">
            <Field data-invalid={isTaken}>
              <FieldLabel htmlFor="versolect-term">
                {__('Term')} {original && <LanguageName language={original} />}
              </FieldLabel>
              <Input id="versolect-term" autoFocus maxLength={MAX_TERM} value={term} aria-invalid={isTaken} onChange={(event) => setTerm(event.target.value)} />
              {isTaken && <FieldError>{__('This term is already in the glossary.')}</FieldError>}
            </Field>
            <SwitchField
              label={__('Never translate')}
              description={__('For names of products and brands.')}
              value={isName}
              onChange={setIsName}
            />
            {!isName &&
              languages
                .filter(({ isDefault }) => !isDefault)
                .map((language) => (
                  <Field key={language.code}>
                    <FieldLabel htmlFor={`versolect-term-${language.code}`}>
                      <LanguageName language={language} />
                    </FieldLabel>
                    <Input
                      id={`versolect-term-${language.code}`}
                      lang={language.code}
                      dir={language.isRtl ? 'rtl' : 'ltr'}
                      maxLength={MAX_TERM}
                      value={translations[language.code] ?? ''}
                      onChange={(event) => setTranslations({ ...translations, [language.code]: event.target.value })}
                    />
                  </Field>
                ))}
            <Field>
              <FieldLabel htmlFor="versolect-term-note">{__('Note')}</FieldLabel>
              <Input
                id="versolect-term-note"
                maxLength={MAX_TERM}
                value={note}
                placeholder={__('For example: the shopping cart in the shop')}
                onChange={(event) => setNote(event.target.value)}
              />
            </Field>
          </FieldGroup>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={onClose}>
              {__('Cancel')}
            </Button>
            <Button type="submit" disabled={!isReady}>
              {__('Save')}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
