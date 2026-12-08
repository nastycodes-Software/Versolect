import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { toast } from 'sonner';
import { api, type ContentFilter, type Guidance, type Language, type ObjectType, type ProblemId, type Settings } from '@/lib/api';
import { config, updateConfig } from '@/lib/config';
import { __, _n } from '@/lib/i18n';

export const useLanguages = () => useQuery({ queryKey: ['languages'], queryFn: api.listLanguages });
export const useCatalog = () => useQuery({ queryKey: ['catalog'], queryFn: api.catalog, staleTime: Infinity });
export const useSettings = () => useQuery({ queryKey: ['settings'], queryFn: api.getSettings });
export const usePostTypes = () => useQuery({ queryKey: ['post-types'], queryFn: api.postTypes });
export const useTaxonomies = () => useQuery({ queryKey: ['taxonomies'], queryFn: api.taxonomies });
export const useIntegrations = () => useQuery({ queryKey: ['integrations'], queryFn: api.integrations });
export const useStatistics = () => useQuery({ queryKey: ['content', 'statistics'], queryFn: api.translationStatistics });

export const useAi = () => useQuery({ queryKey: ['ai'], queryFn: api.ai });
export const useGuidance = () => useQuery({ queryKey: ['guidance'], queryFn: api.guidance });
export const useHealth = () =>
  useQuery({ queryKey: ['health'], queryFn: api.health, enabled: config().canManage, staleTime: 60_000 });

export const useJobs = () =>
  useQuery({
    queryKey: ['jobs'],
    queryFn: api.jobs,
    enabled: config().canManage,
    // Every request also gives WP-Cron a chance to continue.
    refetchInterval: ({ state }) => ((state.data?.pending ?? 0) + (state.data?.running ?? 0) > 0 ? 5000 : false),
  });

export const useContent = (filter: ContentFilter, isEnabled: boolean) =>
  useQuery({
    queryKey: ['content', 'list', filter],
    queryFn: () => api.content(filter),
    placeholderData: keepPreviousData,
    enabled: isEnabled,
  });

export const useTexts = (objectType: ObjectType, objectId: number, lang: string) =>
  useQuery({
    queryKey: ['content', 'texts', objectType, objectId, lang],
    queryFn: () => api.texts(objectType, objectId, lang),
    // Never replace what the user is typing.
    staleTime: Infinity,
    gcTime: 0,
  });

/** Languages appear everywhere: names, coverage, lists. */
function useLanguageMutation<Input, Result>(action: (input: Input) => Promise<Result>, done: string) {
  const client = useQueryClient();

  return useMutation({
    mutationFn: action,
    onSuccess: () => {
      toast.success(done);
      return Promise.all([
        client.invalidateQueries({ queryKey: ['languages'] }),
        client.invalidateQueries({ queryKey: ['content'] }),
      ]);
    },
  });
}

export const useCreateLanguage = () =>
  useLanguageMutation((data: Partial<Language>) => api.createLanguage(data), __('Language added.'));
export const useUpdateLanguage = () =>
  useLanguageMutation(
    ({ code, ...data }: Partial<Language> & { code: string }) => api.updateLanguage(code, data),
    __('Language saved.')
  );
export const useDeleteLanguage = () => useLanguageMutation(api.deleteLanguage, __('Language deleted.'));
export const useSetDefault = () => useLanguageMutation(api.setDefault, __('Default language changed.'));
export const useReorder = () => useLanguageMutation(api.reorder, __('Order saved.'));
export const useInstallPack = () => useLanguageMutation(api.installPack, __('Language pack installed.'));

export function useUpdateSettings() {
  const client = useQueryClient();

  return useMutation({
    mutationFn: (data: Partial<Settings>) => api.updateSettings(data),
    // Switches react at once.
    onMutate: async (changes) => {
      await client.cancelQueries({ queryKey: ['settings'] });
      const before = client.getQueryData<Settings>(['settings']);
      client.setQueryData<Settings>(['settings'], (current) => current && { ...current, ...changes });
      return { before };
    },
    onError: (_error, _changes, context) => client.setQueryData(['settings'], context?.before),
    onSuccess: (saved) => {
      client.setQueryData(['settings'], saved);
      updateConfig({ hasAi: saved.aiTranslation });
      toast.success(__('Settings saved.'), { id: 'settings' });
      return client.invalidateQueries({ queryKey: ['content'] });
    },
  });
}

export function useUpdateGuidance() {
  const client = useQueryClient();

  return useMutation({
    mutationFn: (data: Partial<Guidance>) => api.updateGuidance(data),
    onSuccess: (saved) => {
      client.setQueryData(['guidance'], saved);
      toast.success(__('Settings saved.'), { id: 'settings' });
    },
  });
}

export function useRepair() {
  const client = useQueryClient();

  return useMutation({
    mutationFn: (id: ProblemId) => api.repair(id),
    onSuccess: ({ repaired, problems }) => {
      client.setQueryData(['health'], problems);
      toast.success(_n('%s problem solved.', '%s problems solved.', repaired));
      return client.invalidateQueries({ queryKey: ['content'] });
    },
  });
}
