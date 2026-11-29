const pad = (n: number): string => String(n).padStart(2, "0");

/**
 * Formats a Date as "YYYY-MM-DD" using the LOCAL calendar day
 * (toISOString would convert to UTC and may shift the day).
 */
export const toApiDate = (d: Date): string =>
  `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;

/**
 * Parses an API date ("YYYY-MM-DD", optionally followed by a time part) as a
 * LOCAL date at midnight. Returns null when the input is not parseable.
 */
export const fromApiDate = (s?: string | null): Date | null => {
  if (!s) return null;
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s);
  if (!m) {
    const d = new Date(s);
    return isNaN(d.getTime()) ? null : d;
  }
  const d = new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]));
  return isNaN(d.getTime()) ? null : d;
};

/** Formats an API date for display in Italian (dd/MM/yyyy). */
export const formatApiDateIt = (s?: string | null): string => {
  const d = fromApiDate(s);
  return d ? `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()}` : "";
};

/** Converts any date-picker value (Date, dayjs, string, number) to a Date, or null. */
export const toDate = (v: unknown): Date | null => {
  if (v === null || v === undefined || v === "") return null;
  if (v instanceof Date) return isNaN(v.getTime()) ? null : v;
  if (typeof v === "object" && typeof (v as any).toDate === "function") {
    const d = (v as any).toDate();
    return d instanceof Date && !isNaN(d.getTime()) ? d : null;
  }
  if (typeof v === "string") {
    const d = fromApiDate(v);
    return d;
  }
  const d = new Date(v as number);
  return isNaN(d.getTime()) ? null : d;
};
