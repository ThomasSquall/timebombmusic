/**
 * Avatars are stored by the backend as relative paths (e.g. "avatars/x.png");
 * the navbar prefixes them with REACT_APP_ASSETS_SERVER_URL. Absolute URLs and
 * site-relative paths are returned unchanged; empty values give undefined so
 * MUI's Avatar falls back to its placeholder.
 */
export const avatarUrl = (path?: string | null): string | undefined => {
  if (!path) {
    return undefined;
  }

  if (/^(https?:)?\/\//i.test(path) || path.startsWith("/") || path.startsWith("data:")) {
    return path;
  }

  return (process.env.REACT_APP_ASSETS_SERVER_URL ?? "") + path;
};
