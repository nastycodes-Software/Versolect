/** Stands in for all @wordpress packages, which WordPress provides at runtime. */
import * as React from 'react';
import { vi } from 'vitest';

export { createElement, Fragment, useEffect, useState } from 'react';

export const editor = { id: 1 as number | string, type: 'post', language: 'en', isDirty: false, hasFailed: false, savePost: vi.fn(async () => undefined) };
export const apiFetch = Object.assign(vi.fn(), { use: vi.fn() });
export default apiFetch;

export const select = () => ({
  getCurrentPostId: () => editor.id,
  getCurrentPostType: () => editor.type,
  getCurrentPostAttribute: () => editor.language,
  isEditedPostDirty: () => editor.isDirty,
  didPostSaveRequestFail: () => editor.hasFailed,
});
export const useSelect = <T,>(map: (store: typeof select) => T): T => map(select);
export const useDispatch = () => ({ savePost: editor.savePost });
export const invalidate = vi.fn();
export const dispatch = () => ({ invalidateResolutionForStoreSelector: invalidate });
export const __ = (text: string) => text;
export const _n = (one: string, many: string, count: number) => (count === 1 ? one : many);
export const sprintf = (format: string, ...values: (string | number)[]) => {
  let next = 0;
  return format.replace(/%(?:(\d)\$)?s/g, (_match, position?: string) =>
    String(values[position ? Number(position) - 1 : next++])
  );
};

const Box = ({ children }: { children?: React.ReactNode }) => <div>{children}</div>;
export const PluginDocumentSettingPanel = Box;
export const Notice = ({ children }: { children?: React.ReactNode }) => <div role="alert">{children}</div>;
export const Spinner = () => <div role="status" />;
export const Button = ({ children, disabled, onClick }: React.ButtonHTMLAttributes<HTMLButtonElement>) => (
  <button type="button" disabled={disabled} onClick={onClick}>
    {children}
  </button>
);

interface ToggleProps {
  label: string;
  checked: boolean;
  onChange: (value: boolean) => void;
}
export const ToggleControl = ({ label, checked, onChange }: ToggleProps) => (
  <input type="checkbox" aria-label={label} checked={checked} onChange={(event) => onChange(event.target.checked)} />
);
