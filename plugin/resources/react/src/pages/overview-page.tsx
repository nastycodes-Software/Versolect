import { CheckIcon, CircleDashedIcon, HeartPulseIcon, HistoryIcon, PackageIcon, PencilLineIcon, PlusIcon, TriangleAlertIcon, type LucideIcon } from 'lucide-react';
import { LanguageName } from '@/components/language-name';
import { Page } from '@/components/page';
import { Failure, Loading, Nothing } from '@/components/states';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Item, ItemActions, ItemContent, ItemDescription, ItemGroup, ItemMedia, ItemTitle } from '@/components/ui/item';
import { Progress } from '@/components/ui/progress';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { PackButton } from '@/features/pack-button';
import { useHealth, useJobs, useLanguages, useStatistics } from '@/hooks/queries';
import type { Language, TranslationCoverage, TypeCoverage } from '@/lib/api';
import { config } from '@/lib/config';
import { __, _n, formatNumber } from '@/lib/i18n';
import { href } from '@/lib/router';

export default function OverviewPage() {
  const { data: languages = [] } = useLanguages();
  const { data, error, refetch } = useStatistics();
  const others = languages.filter(({ isDefault }) => !isDefault);

  return (
    <Page title={__('Overview')} description={__('How much of this site is translated, and what is left to do.')}>
      {others.length === 0 ? (
        <Nothing
          icon={PlusIcon}
          title={__('Add a second language')}
          description={__('Then you can translate the content of this site.')}
        >
          {config().canManage && (
            <Button asChild>
              <a href={href('languages', { add: 1 })}>{__('Add language')}</a>
            </Button>
          )}
        </Nothing>
      ) : error ? (
        <Failure error={error} onRetry={() => void refetch()} />
      ) : !data ? (
        <Loading />
      ) : (
        <>
          <Coverage coverage={data.coverage} languages={others} />
          <Tasks languages={languages} />
          <Types types={data.types} languages={others} />
        </>
      )}
    </Page>
  );
}

function Coverage({ coverage, languages }: { coverage: TranslationCoverage[]; languages: Language[] }) {
  return (
    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
      {languages.map((language) => {
        const { translated = 0, drafts = 0, outdated = 0, total = 0, percent = 0 } = coverage.find(({ code }) => code === language.code) ?? {};
        const missing = total - translated - drafts;

        return (
          <Card key={language.code} size="sm">
            <CardHeader>
              <CardTitle>
                <LanguageName language={language} />
              </CardTitle>
              <CardDescription>
                {__('%1$s of %2$s translated', formatNumber(translated), formatNumber(total))}
              </CardDescription>
            </CardHeader>
            <CardContent className="space-y-3">
              <div className="text-3xl font-semibold tracking-tight">
                {formatNumber(percent)}
                <span className="ms-0.5 text-lg font-medium text-muted-foreground">%</span>
              </div>
              <Progress value={percent} className="h-1.5 [&_[style*='-100%']]:hidden" aria-label={__('Translated into %s', language.nativeName)} />
              <div className="flex flex-wrap gap-x-4 gap-y-1 text-xs">
                {missing > 0 && (
                  <Count
                    icon={CircleDashedIcon}
                    text={_n('%s missing', '%s missing', missing)}
                    link={href('content', { missing: language.code })}
                  />
                )}
                {drafts > 0 && (
                  <Count
                    icon={PencilLineIcon}
                    text={_n('%s draft', '%s drafts', drafts)}
                    link={href('content', { drafts: language.code })}
                  />
                )}
                {outdated > 0 && (
                  <Count
                    icon={HistoryIcon}
                    className="text-warning"
                    text={_n('%s original changed', '%s originals changed', outdated)}
                    link={href('content', { outdated: language.code })}
                  />
                )}
                {missing === 0 && drafts === 0 && outdated === 0 && (
                  <span className="flex items-center gap-1.5 text-success">
                    <CheckIcon className="size-3.5" /> {total === 0 ? __('Nothing to translate yet') : __('Everything is translated')}
                  </span>
                )}
              </div>
            </CardContent>
          </Card>
        );
      })}
    </div>
  );
}

interface CountProps {
  icon: LucideIcon;
  text: string;
  link: string;
  className?: string;
}

function Count({ icon: Icon, text, link, className = 'text-muted-foreground' }: CountProps) {
  return (
    <a href={link} className={`flex items-center gap-1.5 underline-offset-4 hover:underline ${className}`}>
      <Icon className="size-3.5" /> {text}
    </a>
  );
}

/** What an administrator should look at. Nothing, if all is well. */
function Tasks({ languages }: { languages: Language[] }) {
  const { data: jobs } = useJobs();
  const { data: health } = useHealth();
  const withoutPack = config().canManage ? languages.filter(({ hasPack }) => !hasPack) : [];

  const problems = health?.reduce((sum, { count }) => sum + count, 0) ?? 0;

  if (withoutPack.length === 0 && !jobs?.failed && problems === 0) {
    return null;
  }

  return (
    <ItemGroup className="gap-2">
      {problems > 0 && (
        <Item variant="outline" role="listitem">
          <ItemMedia variant="icon">
            <HeartPulseIcon className={health?.some(({ isSerious }) => isSerious) ? 'text-destructive' : 'text-warning'} />
          </ItemMedia>
          <ItemContent>
            <ItemTitle>{_n('%s problem with translations', '%s problems with translations', problems)}</ItemTitle>
            <ItemDescription>{__('Visitors or search engines may not find everything.')}</ItemDescription>
          </ItemContent>
          <ItemActions>
            <Button size="sm" variant="outline" asChild>
              <a href={href('health')}>{__('Show')}</a>
            </Button>
          </ItemActions>
        </Item>
      )}
      {withoutPack.map((language) => (
        <Item key={language.code} variant="outline" role="listitem">
          <ItemMedia variant="icon">
            <PackageIcon className="text-warning" />
          </ItemMedia>
          <ItemContent>
            <ItemTitle>{__('WordPress is not installed in this language: %s', language.nativeName)}</ItemTitle>
            <ItemDescription>{__('Dates, forms and messages of WordPress stay in another language.')}</ItemDescription>
          </ItemContent>
          <ItemActions>
            <PackButton code={language.code} />
          </ItemActions>
        </Item>
      ))}
      {jobs && jobs.failed > 0 && (
        <Item variant="outline" role="listitem">
          <ItemMedia variant="icon">
            <TriangleAlertIcon className="text-destructive" />
          </ItemMedia>
          <ItemContent>
            <ItemTitle>{_n('%s background task has failed', '%s background tasks have failed', jobs.failed)}</ItemTitle>
            <ItemDescription>{__('Open the list at the top right to repeat or dismiss them.')}</ItemDescription>
          </ItemContent>
        </Item>
      )}
    </ItemGroup>
  );
}

function Types({ types, languages }: { types: TypeCoverage[]; languages: Language[] }) {
  return (
    <Card size="sm">
      <CardHeader>
        <CardTitle>{__('By type')}</CardTitle>
        <CardDescription>{__('An original and its translations count once.')}</CardDescription>
      </CardHeader>
      <CardContent>
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>{__('Type')}</TableHead>
              <TableHead className="text-end">{__('Total')}</TableHead>
              {languages.map((language) => (
                <TableHead key={language.code} className="text-end">
                  <LanguageName language={language} />
                </TableHead>
              ))}
            </TableRow>
          </TableHeader>
          <TableBody>
            {types.map(({ objectType, subtype, label, total, translated, drafts }) => (
              <TableRow key={`${objectType}:${subtype}`}>
                <TableCell className="font-medium">
                  <a href={href('content', { type: `${objectType}:${subtype}` })} className="underline-offset-4 hover:underline">
                    {label}
                  </a>
                </TableCell>
                <TableCell className="text-end tabular-nums">{formatNumber(total)}</TableCell>
                {languages.map(({ code }) => {
                  const missing = total - (translated[code] ?? 0) - (drafts[code] ?? 0);

                  return (
                    <TableCell key={code} className="text-end tabular-nums">
                      {missing > 0 ? (
                        <a
                          href={href('content', { type: `${objectType}:${subtype}`, missing: code })}
                          className="underline-offset-4 hover:underline"
                          title={_n('%s missing', '%s missing', missing)}
                        >
                          {formatNumber(translated[code] ?? 0)}
                        </a>
                      ) : (
                        <span className="text-muted-foreground">{formatNumber(translated[code] ?? 0)}</span>
                      )}
                    </TableCell>
                  );
                })}
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </CardContent>
    </Card>
  );
}
