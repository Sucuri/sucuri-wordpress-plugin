<?php

/**
 * Code related to the datetime.lib.php interface.
 *
 * PHP version 5+
 *
 * @category   Library
 * @package    Sucuri
 * @subpackage SucuriScanner
 */

if (!defined('SUCURISCAN_INIT') || SUCURISCAN_INIT !== true) {
    if (!headers_sent()) {
        header('HTTP/1.1 403 Forbidden');
    }
    exit(1);
}

/**
 * Single place where the plugin turns timestamps into dates and back.
 *
 * The rules every caller follows:
 *
 *  - Store real Unix timestamps (time()). They are UTC by definition.
 *  - Show a timestamp with format(): it renders it in the display timezone,
 *    which is the plugin's timezone override when one is set, otherwise the
 *    timezone configured in Settings > General.
 *  - Turn a date string into a timestamp with toEpoch(), always naming the
 *    timezone that string was written in.
 *
 * Nothing here calls date() or date_default_timezone_set(): WordPress keeps
 * the PHP default timezone at UTC and expects plugins to leave it alone.
 */
class SucuriScanDateTime
{
    /**
     * Override value that means "follow the WordPress timezone".
     *
     * Every existing install has this value persisted, because reading a
     * missing option writes its default back to the settings file. It is
     * therefore treated as "no override".
     */
    const OVERRIDE_DEFAULT = 'UTC+00.00';

    /**
     * Override value for an explicit choice of UTC.
     *
     * Passes the old validator and the settings form pattern, and older plugin
     * versions compute it as a zero offset, so a downgrade still shows UTC.
     */
    const OVERRIDE_UTC = 'UTC-00.00';

    /**
     * Format used for dates written to text (audit queue lines, the
     * self-hosted log, the last-logins datastore).
     */
    const MYSQL = 'Y-m-d H:i:s';

    /**
     * Timezone for an override value from the plugin settings.
     *
     * @param mixed $value Stored override, for example "UTC+05.50".
     * @return DateTimeZone|null Fixed-offset zone, or null when the value is
     *                           the default, missing or corrupt.
     */
    public static function overrideTimezone($value)
    {
        if ($value === self::OVERRIDE_UTC) {
            return new DateTimeZone('UTC');
        }

        if (!is_string($value)
            || $value === self::OVERRIDE_DEFAULT
            || !preg_match('/^UTC([\-\+])(\d{2})\.(\d{2})\z/', $value, $match)
        ) {
            return null;
        }

        /* the fraction is a share of an hour: .50 is 30 minutes, .75 is 45 */
        $minutes = (int) round(((int) $match[3]) * 60 / 100);

        if ((int) $match[2] > 14) {
            return null;
        }

        return new DateTimeZone(sprintf('%s%s:%02d', $match[1], $match[2], $minutes));
    }

    /**
     * Timezone every date shown by the plugin is rendered in.
     *
     * @return DateTimeZone Override timezone if set, otherwise the site's.
     */
    public static function timezone()
    {
        $override = self::overrideTimezone(SucuriScanOption::getOption(':timezone'));

        return $override ? $override : wp_timezone();
    }

    /**
     * Render a Unix timestamp in a timezone.
     *
     * Deliberately not wp_date(): that one translates month names and runs a
     * filter that other plugins hook into, and several callers compare or
     * export the result as data.
     *
     * @param mixed             $timestamp Unix timestamp; numeric strings are
     *                                     accepted.
     * @param string            $format    PHP date format.
     * @param DateTimeZone|null $timezone  Defaults to the display timezone.
     * @return string Formatted date, or an empty string when $timestamp is
     *                not a number (an unreadable date, never 1970).
     */
    public static function format($timestamp, $format, $timezone = null)
    {
        if (!is_numeric($timestamp)) {
            return '';
        }

        $date = new DateTime('@' . (int) $timestamp);
        $date->setTimezone($timezone instanceof DateTimeZone ? $timezone : self::timezone());

        return $date->format($format);
    }

    /**
     * Date of a relative point in time, such as "today" or "-1 day".
     *
     * @param string            $modifier Relative format understood by PHP.
     * @param DateTimeZone|null $timezone Defaults to the display timezone.
     * @param int|null          $now      Reference timestamp, defaults to now.
     * @return string Date as Y-m-d.
     */
    public static function relative($modifier, $timezone = null, $now = null)
    {
        $timezone = $timezone instanceof DateTimeZone ? $timezone : self::timezone();
        $date = new DateTime('@' . ($now === null ? time() : (int) $now));
        $date->setTimezone($timezone);
        $date->modify($modifier);

        return $date->format('Y-m-d');
    }

    /**
     * Unix timestamp of a date string written in a known timezone.
     *
     * A zone or offset inside the string itself wins over $timezone. Missing
     * hours (spring forward) roll forward and repeated hours (fall back) take
     * the first occurrence, which is how PHP resolves them.
     *
     * @param mixed        $datetime Date string, for example "2026-10-01 17:35:00".
     * @param DateTimeZone $timezone Timezone the string was written in.
     * @return int|false Unix timestamp, or false when it is not a usable date.
     */
    public static function toEpoch($datetime, DateTimeZone $timezone)
    {
        if (!is_string($datetime)
            || trim($datetime) === ''
            || strpos(trim($datetime), '0000-00-00') === 0
        ) {
            return false;
        }

        try {
            $date = new DateTime($datetime, $timezone);
        } catch (Exception $e) {
            return false;
        }

        return $date->getTimestamp();
    }

    /**
     * Unix timestamp of one entry of the last-logins datastore.
     *
     * Newer entries carry the real timestamp in "user_lastlogin_ts". Older ones only
     * have "user_lastlogin", the site's local wall clock with no timezone, so
     * it is read in the site's current timezone. That is exact unless the
     * site's timezone changed after the login was recorded, or, on multisite,
     * unless the login happened on a site with another timezone. The
     * datastore is never rewritten to "fix" it.
     *
     * @param array $entry Decoded datastore line.
     * @return int|false Unix timestamp, or false when the entry has no usable date.
     */
    public static function loginTimestamp($entry)
    {
        if (isset($entry['user_lastlogin_ts'])
            && is_numeric($entry['user_lastlogin_ts'])
            && $entry['user_lastlogin_ts'] > 0
        ) {
            return (int) $entry['user_lastlogin_ts'];
        }

        if (!isset($entry['user_lastlogin'])) {
            return false;
        }

        return self::toEpoch($entry['user_lastlogin'], wp_timezone());
    }

    /**
     * UTC date of an audit queue key, as written into queue lines.
     *
     * Keys are microtime(true) with the dot replaced, such as
     * "1700000000_1234", or "1700000000" when the event landed on a whole
     * second. Either way the integer part is the timestamp.
     *
     * @param string $key Audit queue key.
     * @return string Date in UTC, MYSQL format.
     */
    public static function queueDatetime($key)
    {
        return self::format(self::queueTimestamp($key), self::MYSQL, new DateTimeZone('UTC'));
    }

    /**
     * Unix timestamp of an audit queue key.
     *
     * @param string $key Audit queue key, see queueDatetime().
     * @return int Unix timestamp.
     */
    public static function queueTimestamp($key)
    {
        return (int) $key;
    }

    /**
     * Whole calendar months between a timestamp and now (or $now).
     *
     * @param int      $timestamp Unix timestamp.
     * @param int|null $now       Reference timestamp, defaults to now.
     * @return int Months elapsed, counted in UTC.
     */
    public static function monthsSince($timestamp, $now = null)
    {
        $diff = (new DateTime('@' . ($now === null ? time() : (int) $now)))
            ->diff(new DateTime('@' . (int) $timestamp));

        return $diff->m + ($diff->y * 12);
    }
}
