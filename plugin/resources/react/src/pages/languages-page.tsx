import { useState } from 'react';
import {
  ArrowDownIcon,
  ArrowUpIcon,
  EllipsisVerticalIcon,
  GripVerticalIcon,
  PackageIcon,
  PencilIcon,
  PlusIcon,
  StarIcon,
  Trash2Icon,
} from 'lucide-react';
import { Confirm } from '@/components/confirm';
import { Page } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { LanguageDialog } from '@/features/language-dialog';
import { PackButton } from '@/features/pack-button';
import { useDeleteLanguage, useLanguages, useReorder, useSetDefault } from '@/hooks/queries';
import type { Language } from '@/lib/api';
import { __ } from '@/lib/i18n';
import { navigate, useRoute } from '@/lib/router';
import { cn } from '@/lib/utils';

export default function LanguagesPage() {
  const { params } = useRoute();
  const { data: languages = [] } = useLanguages();
  const [editing, setEditing] = useState<Language | null>(null);
  const [deleting, setDeleting] = useState<Language | null>(null);
  const [dragged, setDragged] = useState<number | null>(null);
  const [target, setTarget] = useState<number | null>(null);
  const remove = useDeleteLanguage();
  const reorder = useReorder();
  const setDefault = useSetDefault();

  const move = (from: number, to: number) => {
    if (from === to || to < 0 || to >= languages.length) {
      return;
    }
    const codes = languages.map(({ code }) => code);
    codes.splice(to, 0, ...codes.splice(from, 1));
    reorder.mutate(Object.fromEntries(codes.map((code, index) => [code, index])));
  };

  return (
    <Page
      title={__('Languages')}
      description={__('The switcher shows them in this order.')}
      actions={
        <Button onClick={() => navigate('languages', { add: 1 })}>
          <PlusIcon /> {__('Add language')}
        </Button>
      }
    >
      <ul className="divide-y overflow-hidden rounded-xl border">
        {languages.map((language, index) => (
          <li
            key={language.code}
            draggable
            onDragStart={() => setDragged(index)}
            onDragEnd={() => {
              setDragged(null);
              setTarget(null);
            }}
            onDragOver={(event) => {
              event.preventDefault();
              setTarget(index);
            }}
            onDrop={() => dragged !== null && move(dragged, index)}
            className={cn('flex items-center gap-3 px-3 py-3 transition-colors', dragged !== null && target === index && 'bg-muted')}
          >
            <GripVerticalIcon className="size-4 shrink-0 cursor-grab text-muted-foreground" aria-hidden="true" />
            <span className="text-xl leading-none" aria-hidden="true">
              {language.flag || '🌐'}
            </span>
            <div className="min-w-0 flex-1">
              <div className="flex flex-wrap items-center gap-2 font-medium">
                <bdi>{language.nativeName}</bdi>
                {language.isDefault && <Badge>{__('Default')}</Badge>}
                {!language.isEnabled && <Badge variant="outline">{__('Hidden')}</Badge>}
                {language.isRtl && <Badge variant="outline">{__('Right to left')}</Badge>}
              </div>
              <div className="text-xs text-muted-foreground">
                {language.englishName} · {language.code} · {language.locale}
              </div>
            </div>
            {!language.hasPack && (
              <div className="hidden items-center gap-2 text-xs text-muted-foreground sm:flex">
                <PackageIcon className="size-3.5 text-warning" /> {__('Language pack missing')}
                <PackButton code={language.code} />
              </div>
            )}
            <DropdownMenu>
              <DropdownMenuTrigger asChild>
                <Button size="icon-sm" variant="ghost" aria-label={__('Actions for %s', language.nativeName)}>
                  <EllipsisVerticalIcon />
                </Button>
              </DropdownMenuTrigger>
              <DropdownMenuContent align="end" className="min-w-48">
                <DropdownMenuItem onSelect={() => setEditing(language)}>
                  <PencilIcon /> {__('Edit')}
                </DropdownMenuItem>
                {!language.isDefault && (
                  <DropdownMenuItem onSelect={() => setDefault.mutate(language.code)}>
                    <StarIcon /> {__('Make default')}
                  </DropdownMenuItem>
                )}
                <DropdownMenuItem disabled={index === 0} onSelect={() => move(index, index - 1)}>
                  <ArrowUpIcon /> {__('Move up')}
                </DropdownMenuItem>
                <DropdownMenuItem disabled={index === languages.length - 1} onSelect={() => move(index, index + 1)}>
                  <ArrowDownIcon /> {__('Move down')}
                </DropdownMenuItem>
                {!language.isDefault && (
                  <>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem variant="destructive" onSelect={() => setDeleting(language)}>
                      <Trash2Icon /> {__('Delete')}
                    </DropdownMenuItem>
                  </>
                )}
              </DropdownMenuContent>
            </DropdownMenu>
          </li>
        ))}
      </ul>

      {(editing || params.add) && (
        <LanguageDialog
          language={editing}
          onClose={() => {
            setEditing(null);
            navigate('languages', {}, { replace: true });
          }}
        />
      )}
      <Confirm
        isOpen={deleting !== null}
        onClose={() => setDeleting(null)}
        title={__('Delete %s?', deleting?.nativeName ?? '')}
        description={__('Its posts and terms stay, but they are no longer linked to their translations.')}
        action={__('Delete')}
        isDestructive
        onConfirm={() => deleting && remove.mutate(deleting.code)}
      />
    </Page>
  );
}
