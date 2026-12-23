import { lazy, Suspense, useEffect, useRef, type ComponentType, type LazyExoticComponent } from 'react';
import { QueryClientProvider } from '@tanstack/react-query';
import { LockIcon } from 'lucide-react';
import { Direction } from 'radix-ui';
import { AppHeader } from '@/features/app-header';
import { AppSidebar } from '@/features/app-sidebar';
import { MadeBy } from '@/features/credits';
import { administration, translation } from '@/features/navigation';
import { selectedItems } from '@/features/xliff-export';
import { Failure, Loading, Nothing } from '@/components/states';
import { SidebarInset, SidebarProvider } from '@/components/ui/sidebar';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { useLanguages } from '@/hooks/queries';
import { client } from '@/lib/client';
import { config } from '@/lib/config';
import { __ } from '@/lib/i18n';
import { isRtl } from '@/lib/platform';
import { navigate, useRoute } from '@/lib/router';

/** Every view is a file of its own that loads when somebody opens it. */
const VIEWS: Record<string, { view: LazyExoticComponent<ComponentType>; isForAdmins?: boolean }> = {
  '': { view: lazy(() => import('@/pages/overview-page')) },
  content: { view: lazy(() => import('@/pages/content-page')) },
  translate: { view: lazy(() => import('@/pages/translate-page')) },
  strings: { view: lazy(() => import('@/pages/strings-page')), isForAdmins: true },
  files: { view: lazy(() => import('@/pages/files-page')) },
  languages: { view: lazy(() => import('@/pages/languages-page')), isForAdmins: true },
  health: { view: lazy(() => import('@/pages/health-page')), isForAdmins: true },
  settings: { view: lazy(() => import('@/pages/settings-page')), isForAdmins: true },
};
const SetupPage = lazy(() => import('@/pages/setup-page'));

function View() {
  const { path } = useRoute();
  const languages = useLanguages();
  const { canManage } = config();
  const { view: Current, isForAdmins } = VIEWS[path[0] ?? ''] ?? VIEWS[''];

  if (languages.isError || languages.isPending) {
    return (
      <div className="mx-auto w-full max-w-5xl p-8">
        {languages.isError ? <Failure error={languages.error} onRetry={() => void languages.refetch()} /> : <Loading />}
      </div>
    );
  }

  if (languages.data.length === 0 || (isForAdmins && !canManage)) {
    return (
      <div className="mx-auto w-full max-w-5xl p-8">
        <Nothing
          icon={LockIcon}
          title={languages.data.length === 0 ? __('There are no languages yet') : __('Only for administrators')}
          description={__('Ask an administrator of this site.')}
        />
      </div>
    );
  }

  return <Current />;
}

/** The scrolling part of the page. After a change of the view, screen readers and the keyboard continue here. */
function Content() {
  const { path } = useRoute();
  const area = useRef<HTMLDivElement>(null);
  const last = useRef(path[0] ?? '');
  const current = path[0] ?? '';
  const name =
    current === 'translate'
      ? __('Translate')
      : ([...translation(), ...administration()].find((item) => item.path === current)?.label ?? __('Overview'));

  useEffect(() => {
    document.title = `${name} ‹ Versolect`;

    if (last.current !== current) {
      last.current = current;
      area.current?.focus();
    }
  }, [current, name]);

  return (
    <div ref={area} role="region" aria-label={name} tabIndex={-1} className="min-h-0 flex-1 overflow-y-auto outline-hidden">
      <Suspense fallback={waiting}>
        <View />
      </Suspense>
    </div>
  );
}

const waiting = (
  <div className="mx-auto w-full max-w-5xl p-8">
    <Loading />
  </div>
);

/** Navigation and view, or only the setup as long as there are no languages. */
function Shell() {
  const { data: languages } = useLanguages();

  if (languages?.length === 0 && config().canManage) {
    return (
      <section className="flex h-full flex-col">
        <div className="min-h-0 flex-1 overflow-y-auto">
          <Suspense fallback={waiting}>
            <SetupPage />
          </Suspense>
        </div>
        <MadeBy />
      </section>
    );
  }

  return (
    <SidebarProvider className="relative h-full min-h-0 overflow-hidden">
      <AppSidebar />
      <SidebarInset className="min-w-0">
        <AppHeader />
        <Content />
        <MadeBy />
      </SidebarInset>
    </SidebarProvider>
  );
}

export function App() {
  useEffect(() => {
    // "Export" in a list of posts or terms leads here.
    if (selectedItems().length > 0 && window.location.hash === '') {
      navigate('files', {}, { replace: true });
    }
  }, []);

  return (
    <QueryClientProvider client={client}>
      <Direction.Provider dir={isRtl ? 'rtl' : 'ltr'}>
        <TooltipProvider delayDuration={300}>
          <div className="h-[calc(100dvh-var(--wp-admin--admin-bar--height,32px))]">
            <Shell />
          </div>
          <Toaster position={isRtl ? 'bottom-left' : 'bottom-right'} dir={isRtl ? 'rtl' : 'ltr'} />
        </TooltipProvider>
      </Direction.Provider>
    </QueryClientProvider>
  );
}
