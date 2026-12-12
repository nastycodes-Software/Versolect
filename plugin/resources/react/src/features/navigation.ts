import {
  ActivityIcon,
  FileTextIcon,
  LanguagesIcon,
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
];

export const administration = (): Destination[] =>
  config().canManage
    ? [
        { path: 'languages', label: __('Languages'), icon: LanguagesIcon },
      ]
    : [];
