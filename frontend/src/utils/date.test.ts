import { formatApiDateIt, fromApiDate, toApiDate, toDate } from "./date";

describe("date utils", () => {
  it("toApiDate uses the local calendar day", () => {
    expect(toApiDate(new Date(2024, 0, 5, 0, 30))).toBe("2024-01-05");
    expect(toApiDate(new Date(2024, 11, 31, 23, 59))).toBe("2024-12-31");
  });

  it("fromApiDate parses as local midnight", () => {
    const d = fromApiDate("2024-03-09") as Date;
    expect(d.getFullYear()).toBe(2024);
    expect(d.getMonth()).toBe(2);
    expect(d.getDate()).toBe(9);
    expect(d.getHours()).toBe(0);
  });

  it("round-trips", () => {
    expect(toApiDate(fromApiDate("2025-10-26") as Date)).toBe("2025-10-26");
  });

  it("handles invalid input", () => {
    expect(fromApiDate("")).toBeNull();
    expect(fromApiDate(null)).toBeNull();
    expect(fromApiDate("nope")).toBeNull();
  });

  it("formats in Italian", () => {
    expect(formatApiDateIt("2024-03-09")).toBe("09/03/2024");
  });

  it("toDate accepts dayjs-like objects", () => {
    const d = new Date(2024, 4, 1);
    expect(toDate({ toDate: () => d })).toBe(d);
    expect(toDate(null)).toBeNull();
  });
});
