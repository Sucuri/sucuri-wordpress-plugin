/**
 * Every plugin page renders with all %%SUCURI.X%% placeholders resolved.
 *
 * Templates are filled in one pass, so a placeholder passed
 * as a value is never resolved and ships as literal text. The pagination lists
 * below were the callers that relied on the old second pass; each one renders
 * a page-1 link as soon as it has one row, so the test seeds a login and a
 * failed login to make sure those links are on the page it checks.
 */
import { test, expect } from "../../support/fixtures";
import { submitLogin, withFreshUser } from "../../support/auth";
import { adminUser } from "../../support/env";

const PAGES = [
  "sucuriscan",
  "sucuriscan_firewall",
  "sucuriscan_2fa",
  "sucuriscan_events_reporting",
  "sucuriscan_headers_management",
  "sucuriscan_hardening_prevention",
  "sucuriscan_post_hack_actions",
  "sucuriscan_lastlogins",
  "sucuriscan_settings",
];

test("plugin pages contain no unresolved template placeholders", async ({
  page,
  browser,
}) => {
  await withFreshUser(browser, (p) => submitLogin(p, adminUser));
  await withFreshUser(browser, (p) =>
    submitLogin(p, { ...adminUser, pass: "not-the-password" }),
  );

  for (const slug of PAGES) {
    await page.goto(`/wp-admin/admin.php?page=${slug}`);
    expect(await page.content(), slug).not.toContain("%%SUCURI.");
  }

  const link = (href: string) =>
    page.locator(`a.sucuriscan-pagination-link[href$="${href}"]`).first();

  await page.goto("/wp-admin/admin.php?page=sucuriscan_lastlogins");
  await expect(link("page=sucuriscan_lastlogins&paged=1")).toBeAttached();
  await expect(
    link("page=sucuriscan_lastlogins&paged=1#failed"),
  ).toBeAttached();

  await page.goto("/wp-admin/admin.php?page=sucuriscan_post_hack_actions");
  await expect(
    link("page=sucuriscan_post_hack_actions&paged=1"),
  ).toBeAttached();
});
