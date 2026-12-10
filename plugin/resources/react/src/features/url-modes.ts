import type { Settings } from '@/lib/api';
import { __ } from '@/lib/i18n';

export const urlModes = (): { value: Settings['urlMode']; label: string; example: string }[] => [
  { value: 'prefix', label: __('Directory'), example: 'example.com/de/' },
  { value: 'subdomain', label: __('Subdomain'), example: 'de.example.com' },
  { value: 'domain', label: __('Own domain'), example: 'example.de' },
  { value: 'query', label: __('Parameter'), example: 'example.com/?lang=de' },
];
