/**
 * Support for the Last Logins timezone spec.
 *
 * Typed seam over tests/e2e-seed-last-logins.sh — see that script for the
 * exact instants it writes and why they are seeded rather than produced live.
 */
import { runPluginScript, wp } from "./wp-cli";

const SEED_SCRIPT = "tests/e2e-seed-last-logins.sh";

/** Replace the last-logins and failed-logins datastores with known entries. */
export function seedLastLogins(): void {
  runPluginScript(SEED_SCRIPT, "seed");
}

/** Raw lines of the last-logins datastore, header excluded. */
export function readLastLoginsLines(): Record<string, unknown>[] {
  const raw = wp("eval", "echo file_get_contents(sucuriscan_lastlogins_datastore_filepath());");
  return raw
    .split("\n")
    .slice(1)
    .filter((line) => line.trim() !== "")
    .map((line) => JSON.parse(line) as Record<string, unknown>);
}
