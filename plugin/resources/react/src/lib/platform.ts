export const isMac = /Mac|iPhone|iPad/.test(navigator.userAgent);

/** The direction of the admin, which WordPress sets. */
export const isRtl = document.documentElement.dir === 'rtl';
