/**
 * The parts of the WordPress packages that Versolect uses. WordPress provides
 * them at runtime.
 */
declare module '@wordpress/element' {
  export { createElement, Fragment, useEffect, useState } from 'react';
}

declare module '@wordpress/plugins' {
  import type { ComponentType } from 'react';
  export function registerPlugin(name: string, settings: { render: ComponentType; icon?: string }): void;
}

declare module '@wordpress/edit-post' {
  import type { ComponentType, ReactNode } from 'react';
  export const PluginDocumentSettingPanel:
    | ComponentType<{ name: string; title: string; className?: string; children?: ReactNode }>
    | undefined;
}

declare module '@wordpress/editor' {
  /** Since WordPress 6.6, also in the site editor. */
  export { PluginDocumentSettingPanel } from '@wordpress/edit-post';
}

declare module '@wordpress/data' {
  export interface EditorSelectors {
    getCurrentPostId(): number | string | null;
    getCurrentPostType(): string | null;
    getCurrentPostAttribute(name: string): unknown;
    isEditedPostDirty(): boolean;
    didPostSaveRequestFail(): boolean;
  }
  export interface EditorActions {
    savePost(): Promise<void>;
  }
  export interface CoreActions {
    invalidateResolutionForStoreSelector(selector: string): void;
  }
  /** Undefined where the editor is not loaded. */
  export function select(store: 'core/editor'): EditorSelectors | undefined;
  export function dispatch(store: 'core'): CoreActions;
  export function useSelect<T>(map: (store: typeof select) => T, deps?: readonly unknown[]): T;
  export function useDispatch(store: 'core/editor'): EditorActions;
}

declare module '@wordpress/components' {
  import type { ComponentType, ReactNode } from 'react';
  interface Control {
    label: string;
    help?: string;
    disabled?: boolean;
    __nextHasNoMarginBottom?: boolean;
    __next40pxDefaultSize?: boolean;
  }
  export const Button: ComponentType<{
    size?: 'small';
    variant?: 'primary' | 'secondary' | 'link';
    className?: string;
    disabled?: boolean;
    onClick?: () => void;
    children?: ReactNode;
  }>;
  export const Disabled: ComponentType<{ children?: ReactNode }>;
  export const Notice: ComponentType<{ status: 'error' | 'warning'; isDismissible?: boolean; children?: ReactNode }>;
  export const PanelBody: ComponentType<{ title: string; children?: ReactNode }>;
  export const SelectControl: <Value extends string>(
    props: Control & { value: Value; options: { value: Value; label: string }[]; onChange: (value: Value) => void }
  ) => ReactNode;
  export const Spinner: ComponentType;
  export const ToggleControl: ComponentType<Control & { checked: boolean; onChange: (value: boolean) => void }>;
}

declare module '@wordpress/blocks' {
  import type { ComponentType } from 'react';
  import type { select } from '@wordpress/data';
  export function registerBlockType<Attributes>(
    name: string,
    settings: {
      edit: ComponentType<{ attributes: Attributes; setAttributes: (changes: Partial<Attributes>) => void }>;
      save: () => null;
    }
  ): void;
  /** Since WordPress 6.7. */
  export const registerBlockBindingsSource:
    | ((source: {
        name: string;
        label?: string;
        getValues?: (context: { select: typeof select; bindings: Record<string, unknown> }) => Record<string, unknown>;
        canUserEditValue?: () => boolean;
      }) => void)
    | undefined;
}

declare module '@wordpress/block-editor' {
  import type { ComponentType, HTMLAttributes, ReactNode } from 'react';
  export const InspectorControls: ComponentType<{ children?: ReactNode }>;
  export function useBlockProps(): HTMLAttributes<HTMLDivElement>;
}

declare module '@wordpress/hooks' {
  export function addFilter<Value>(
    hook: string,
    namespace: string,
    callback: (value: Value, name: string) => Value
  ): void;
}

declare module '@wordpress/server-side-render' {
  import type { ComponentType } from 'react';
  const ServerSideRender: ComponentType<{ block: string; attributes: object }>;
  export default ServerSideRender;
}

declare module '@wordpress/i18n' {
  export function __(text: string, domain?: string): string;
  export function _n(one: string, many: string, count: number, domain?: string): string;
  export function sprintf(format: string, ...values: (string | number)[]): string;
}

declare module '@wordpress/api-fetch' {
  export interface Options {
    path?: string;
    method?: string;
    data?: Record<string, unknown>;
  }
  type Middleware = (options: Options, next: (options: Options) => Promise<unknown>) => Promise<unknown>;
  const apiFetch: {
    <Result>(options: Options): Promise<Result>;
    use(middleware: Middleware): void;
  };
  export default apiFetch;
}
