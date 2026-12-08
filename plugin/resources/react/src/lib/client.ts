import { MutationCache, QueryClient } from '@tanstack/react-query';
import { toast } from 'sonner';

export const client = new QueryClient({
  defaultOptions: {
    queries: { staleTime: 30_000, retry: 1, refetchOnWindowFocus: false },
  },
  // Whatever fails, the user learns about it.
  mutationCache: new MutationCache({ onError: (error) => void toast.error(error.message) }),
});
