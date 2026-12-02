/**
 * Last Logins dates across timezones.
 *
 * Regression for the report that successful logins (All Users, Admins) and
 * failed logins showed a timezone offset apart, with the Timezone Override
 * moving both tabs equally so the gap never closed. Every tab must render the
 * same instant identically, for entries written by older plugin versions too.
 *
 * The site runs on America/New_York so daylight saving time is exercised:
 * the seeded legacy entry is in winter (EST), the others in summer (EDT).
 */
import { test, expect } from "../../support/fixtures";
import type { Page } from "@playwright/test";
import { login, withFreshUser } from "../../support/auth";
import { testAdminUser } from "../../support/env";
import { readLastLoginsLines, seedLastLogins } from "../../support/last-logins";
import {
  restoreRawOptions,
  snapshotRawOptions,
  updateOption,
  wp,
  type RawOptionSnapshot,
} from "../../support/wp-cli";

const LAST_LOGINS_URL = "/wp-admin/admin.php?page=sucuriscan_lastlogins";
const SITE_OPTIONS = ["timezone_string", "gmt_offset", "date_format", "time_format"] as const;
let siteOptions: Map<string, RawOptionSnapshot | null>;

async function expectTabs(
  page: Page,
  dates: { current: string; legacy: string },
): Promise<void> {
  await page.goto(LAST_LOGINS_URL);

  const allUsers = page.getByTestId("sucuriscan_last_logins_table");
  await expect(allUsers.locator("tr", { hasText: "current.example" })).toContainText(dates.current);
  await expect(allUsers.locator("tr", { hasText: "legacy.example" })).toContainText(dates.legacy);

  /* each admin row nests a table of its logins; match the innermost rows */
  const admins = page.getByTestId("sucuriscan_successful_logins_table").locator("tr:not(:has(tr))");
  await expect(admins.filter({ hasText: "192.0.2.20" })).toContainText(dates.current);
  await expect(admins.filter({ hasText: "192.0.2.10" })).toContainText(dates.legacy);

  /* the failed login was seeded at the same instant as the current login */
  const failed = page.getByTestId("sucuriscan_failedlogins_table");
  await expect(failed.locator("tr", { hasText: "intruder" })).toContainText(dates.current);
}

/** Wall clock in New York for an instant, in the site format set below. */
function newYork(instant: Date): string {
  const parts = new Intl.DateTimeFormat("en-CA", {
    timeZone: "America/New_York",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
    hourCycle: "h23",
  }).formatToParts(instant);
  const get = (type: string) => parts.find((part) => part.type === type)?.value;
  return `${get("year")}-${get("month")}-${get("day")} ${get("hour")}:${get("minute")}`;
}

test.describe("Last Logins timezone", () => {
  test.beforeEach(() => {
    siteOptions = snapshotRawOptions(SITE_OPTIONS);
    wp("option", "update", "timezone_string", "America/New_York");
    wp("option", "update", "date_format", "Y-m-d");
    wp("option", "update", "time_format", "H:i");
    seedLastLogins();
  });

  test.afterEach(() => {
    restoreRawOptions(siteOptions);
  });

  test("every tab shows the WordPress timezone by default", async ({ page }) => {
    await expectTabs(page, { current: "2026-07-01 10:00", legacy: "2026-01-15 08:16" });
  });

  test("every tab follows an explicit UTC override", async ({ page }) => {
    updateOption("sucuriscan_timezone", "UTC-00.00");
    await expectTabs(page, { current: "2026-07-01 14:00", legacy: "2026-01-15 13:16" });
  });

  test("every tab follows a fractional offset override", async ({ page }) => {
    updateOption("sucuriscan_timezone", "UTC+05.75");
    await expectTabs(page, { current: "2026-07-01 19:45", legacy: "2026-01-15 19:01" });
  });

  test("a live login is stored as a timestamp and shown in site time", async ({
    page,
    browser,
  }) => {
    const before = new Date();
    await withFreshUser(browser, (fresh) => login(fresh, testAdminUser));
    const after = new Date();

    const entry = readLastLoginsLines().pop() ?? {};
    expect(entry.user_login).toBe(testAdminUser.login);
    const stored = Number(entry.user_lastlogin_ts) * 1000;
    /* a minute of slack: the container clock can drift from the host's */
    expect(stored).toBeGreaterThanOrEqual(before.getTime() - 60_000);
    expect(stored).toBeLessThanOrEqual(after.getTime() + 60_000);

    /* the copy kept for older plugin versions is New York wall clock */
    expect(String(entry.user_lastlogin).slice(0, 16)).toBe(newYork(new Date(stored)));

    await page.goto(LAST_LOGINS_URL);
    await expect(
      page.getByTestId("sucuriscan_last_logins_table").locator("tr").first(),
    ).toContainText(newYork(new Date(stored)));
  });
});
