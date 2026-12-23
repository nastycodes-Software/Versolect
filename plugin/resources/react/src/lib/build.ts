/** Where the scripts come from. */
export interface Build {
  /** Number of the release build on GitHub. Null if somebody built them on their own computer. */
  number: string | null;
  /** Short hash and subject of the commit. */
  commit: string;
  subject: string;
  /** When they were built, ISO 8601. */
  date: string;
  /** Whether there were changes that no commit contains. */
  isModified: boolean;
}

/** Vite puts it in. Null if the sources came without their Git history. */
declare const __VERSOLECT_BUILD__: Build | null;

export const build = __VERSOLECT_BUILD__;
