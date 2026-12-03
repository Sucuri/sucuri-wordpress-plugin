#!/bin/bash
set -e

# Fixtures for the Last Logins timezone spec.
#
# Runs inside the wp-env cli container (cwd = WP docroot, /var/www/html),
# invoked from playwright/support/last-logins.ts via runPluginScript().
#
#   seed   Replace the last-logins and failed-logins datastores with entries
#          at known instants, so the spec can assert exact rendered dates:
#
#          - a successful login written by plugin <= 2.8.1: only the site-local
#            wall clock "2026-01-15 08:16:00" (New York, EST = 13:16 UTC);
#          - a successful login written by this version: 1782914400
#            (2026-07-01 14:00 UTC = 10:00 EDT), plus its local wall clock;
#          - a failed login at the same instant, 1782914400.
#
# Seeding instead of logging in with bad credentials keeps the failed-login
# assertion deterministic (see the skip note in features/last-logins.spec.ts).
# The spec's datastore snapshot (fixtures.ts) restores the real files.
#
# `wp eval` runs WITHOUT --skip-plugins: every call below is plugin code.
#
# EDITING NOTE: the PHP block is passed to `wp eval` inside single quotes, so
# the PHP itself must not contain a single quote.

case "${1:-}" in
    seed)
        wp eval '
$admin = get_user_by("login", "admin");
$header = "<?php exit(0); ?>\n";
$legacy = array(
    "user_id" => $admin->ID,
    "user_login" => $admin->user_login,
    "user_remoteaddr" => "192.0.2.10",
    "user_hostname" => "legacy.example",
    "user_lastlogin" => "2026-01-15 08:16:00",
);
$current = array(
    "user_id" => $admin->ID,
    "user_login" => $admin->user_login,
    "user_remoteaddr" => "192.0.2.20",
    "user_hostname" => "current.example",
    "user_lastlogin" => "2026-07-01 10:00:00",
    "user_lastlogin_ts" => 1782914400,
);
$failed = array(
    "user_login" => "intruder",
    "attempt_time" => 1782914400,
    "remote_addr" => "192.0.2.30",
    "user_agent" => "e2e",
);

file_put_contents(
    sucuriscan_lastlogins_datastore_filepath(),
    $header . wp_json_encode($legacy) . "\n" . wp_json_encode($current) . "\n"
);
file_put_contents(sucuriscan_failed_logins_datastore_path(), $header . wp_json_encode($failed) . "\n");
@unlink(SucuriScan::dataStorePath("sucuri-oldfailedlogins.php"));
'
        ;;
    *)
        echo "usage: $(basename "$0") <seed>" >&2
        exit 64
        ;;
esac
