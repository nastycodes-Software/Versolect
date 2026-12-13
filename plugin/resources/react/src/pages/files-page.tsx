import { ArrowLeftRightIcon } from 'lucide-react';
import { Page } from '@/components/page';
import { Nothing } from '@/components/states';
import { ExportCard, selectedItems } from '@/features/xliff-export';
import { ImportCard } from '@/features/xliff-import';
import { useLanguages } from '@/hooks/queries';
import { __ } from '@/lib/i18n';
import { useRoute } from '@/lib/router';

/** Files for translators and translation programs. */
export default function FilesPage() {
  const { data: languages = [] } = useLanguages();
  const { params } = useRoute();
  const items = selectedItems(params.export ? `export=${params.export}` : undefined);

  return (
    <Page
      title={__('Translation files')}
      description={__('Send texts to translators as XLIFF, the format of every translation program, and import their work.')}
    >
      {languages.length < 2 ? (
        <Nothing icon={ArrowLeftRightIcon} title={__('Add a second language first')} />
      ) : (
        <div className="grid items-start gap-6 lg:grid-cols-2">
          <ExportCard key={params.export} languages={languages} selected={items} />
          <ImportCard languages={languages} />
        </div>
      )}
    </Page>
  );
}
