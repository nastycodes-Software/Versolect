import {
  ActivityIcon,
  FileTextIcon,
  HeartPulseIcon,
  ArrowLeftRightIcon,
  LanguagesIcon,
  SettingsIcon,
  TypeIcon,
  type LucideIcon,
} from 'lucide-react';
import { config } from '@/lib/config';
import { __ } from '@/lib/i18n';

export interface Destination {
  path: string;
  label: string;
  icon: LucideIcon;
}

export const translation = (): Destination[] => [
  { path: '', label: __('Overview'), icon: ActivityIcon },
  { path: 'content', label: __('Content'), icon: FileTextIcon },
  ...(config().canManage && config().hasStrings ? [{ path: 'strings', label: __('Site texts'), icon: TypeIcon }] : []),
  { path: 'files', label: __('Translation files'), icon: ArrowLeftRightIcon },
];

export const administration = (): Destination[] =>
  config().canManage
    ? [
        { path: 'languages', label: __('Languages'), icon: LanguagesIcon },
        { path: 'health', label: __('Health'), icon: HeartPulseIcon },
        { path: 'settings', label: __('Settings'), icon: SettingsIcon },
      ]
    : [];
