<?php declare(strict_types=1);

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

/**
 * SucuriScanDateTime is the one place dates are stored, shown and parsed.
 *
 * Reported symptoms this guards against: successful and failed logins shown
 * a timezone offset apart, queued audit logs dated 1970, and audit filters
 * landing on the wrong day.
 */
final class DateTimeTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    /** @var string Plugin timezone override returned by the settings cache. */
    private $override = SucuriScanDateTime::OVERRIDE_DEFAULT;

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();

        Functions\when('__')->returnArg();
        Functions\when('get_option')->justReturn(false);
        Functions\when('wp_cache_set')->justReturn(true);
        Functions\when('wp_cache_delete')->justReturn(true);
        Functions\when('get_home_path')->justReturn(__DIR__);
        Functions\when('wp_cache_get')->alias(function () {
            return array('sucuriscan_timezone' => $this->override);
        });

        $GLOBALS['__test_wp_timezone'] = 'America/New_York';
        $_SERVER['SERVER_SOFTWARE'] = 'apache';
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__test_wp_timezone']);
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * @dataProvider overrides
     */
    public function testOverrideTimezone($value, $expected)
    {
        $zone = SucuriScanDateTime::overrideTimezone($value);

        $this->assertSame($expected, $zone ? $zone->getName() : null);
    }

    public function overrides()
    {
        return array(
            'default means follow WordPress' => array('UTC+00.00', null),
            'explicit UTC' => array('UTC-00.00', 'UTC'),
            'whole hours' => array('UTC-07.00', '-07:00'),
            'half hour is 30 minutes' => array('UTC+05.50', '+05:30'),
            'three quarters is 45 minutes' => array('UTC+05.75', '+05:45'),
            'negative half hour' => array('UTC-03.50', '-03:30'),
            'two digit hours' => array('UTC+12.75', '+12:45'),
            'out of range' => array('UTC+99.00', null),
            'corrupt' => array('UTC+5', null),
            'not a string' => array(false, null),
        );
    }

    public function testDisplayTimezoneFollowsWordPressByDefault()
    {
        $this->assertSame('America/New_York', SucuriScanDateTime::timezone()->getName());
    }

    public function testDisplayTimezoneHonorsOverride()
    {
        $this->override = SucuriScanDateTime::OVERRIDE_UTC;
        $this->assertSame('UTC', SucuriScanDateTime::timezone()->getName());

        $this->override = 'UTC+05.50';
        $this->assertSame('+05:30', SucuriScanDateTime::timezone()->getName());
    }

    public function testFormatAcrossDaylightSavingTime()
    {
        $ny = new DateTimeZone('America/New_York');

        /* clocks jump from 01:59:59 EST to 03:00:00 EDT on 2026-03-08 */
        $this->assertSame('2026-03-08 01:59:59 EST', SucuriScanDateTime::format(1772953199, 'Y-m-d H:i:s T', $ny));
        $this->assertSame('2026-03-08 03:00:00 EDT', SucuriScanDateTime::format(1772953200, 'Y-m-d H:i:s T', $ny));
    }

    public function testFormatAcceptsNumericStringsAndBlanksTheRest()
    {
        $utc = new DateTimeZone('UTC');

        $this->assertSame('2023-11-14 22:13:20', SucuriScanDateTime::format('1700000000', 'Y-m-d H:i:s', $utc));
        $this->assertSame('', SucuriScanDateTime::format('', 'Y-m-d', $utc));
        $this->assertSame('', SucuriScanDateTime::format(false, 'Y-m-d', $utc));
        $this->assertSame('', SucuriScanDateTime::format(null, 'Y-m-d', $utc));
        $this->assertSame('', SucuriScan::datetime(false));
    }

    /**
     * @dataProvider epochs
     */
    public function testToEpoch($datetime, $zone, $expected)
    {
        $this->assertSame($expected, SucuriScanDateTime::toEpoch($datetime, new DateTimeZone($zone)));
    }

    public function epochs()
    {
        return array(
            'site local wall clock' => array('2026-10-01 17:35:00', 'Europe/Berlin', 1790868900),
            'eastern summer time' => array('2026-09-30 08:16:00', 'America/New_York', 1790770560),
            'eastern winter time' => array('2026-01-15 08:16:00', 'America/New_York', 1768482960),
            /* 02:30 does not exist on 2026-03-08 in New York; PHP rolls forward to 03:30 EDT */
            'spring forward gap' => array('2026-03-08 02:30:00', 'America/New_York', 1772955000),
            /* 01:30 happens twice on 2026-11-01; PHP takes the first (EDT) */
            'fall back overlap' => array('2026-11-01 01:30:00', 'America/New_York', 1793511000),
            'embedded offset wins' => array('2026-10-01T17:35:00+00:00', 'Europe/Berlin', 1790876100),
            'garbage' => array('not a date', 'UTC', false),
            'out of range month' => array('2026-13-01', 'UTC', false),
            'zero date' => array('0000-00-00 00:00:00', 'UTC', false),
            'empty' => array('', 'UTC', false),
        );
    }

    public function testToEpochRejectsNonStrings()
    {
        $this->assertFalse(SucuriScanDateTime::toEpoch(null, new DateTimeZone('UTC')));
        $this->assertFalse(SucuriScanDateTime::toEpoch(1700000000, new DateTimeZone('UTC')));
    }

    public function testRelativeDatesUseTheDisplayTimezone()
    {
        /* 2026-10-02 03:00 UTC is still the evening of Oct 1 in New York */
        $this->assertSame('2026-10-01', SucuriScanDateTime::relative('today', null, 1790910000));
        $this->assertSame('2026-09-30', SucuriScanDateTime::relative('-1 day', null, 1790910000));

        /* 2026-10-01 20:00 UTC is already Oct 2 in India */
        $india = SucuriScanDateTime::overrideTimezone('UTC+05.50');
        $this->assertSame('2026-10-02', SucuriScanDateTime::relative('today', $india, 1790884800));
        $this->assertSame('2026-09-28', SucuriScanDateTime::relative('monday this week', $india, 1790884800));
    }

    public function testQueueKeysWithAndWithoutFraction()
    {
        $this->assertSame('2023-11-14 22:13:20', SucuriScanDateTime::queueDatetime('1700000000_1234'));
        $this->assertSame('2023-11-14 22:13:20', SucuriScanDateTime::queueDatetime('1700000000'));
        $this->assertSame(1700000000, SucuriScanDateTime::queueTimestamp('1700000000_1234'));
        $this->assertSame(1700000000, SucuriScanDateTime::queueTimestamp('1700000000'));
    }

    /**
     * A last-logins datastore mixes lines written before and after the fix;
     * nothing rewrites it, so every shape must read back correctly.
     */
    public function testLoginTimestampOnMixedDatastoreLines()
    {
        $lines = array(
            /* new: real timestamp wins over the local string */
            '{"user_login":"a","user_lastlogin":"2026-10-04 09:00:00","user_lastlogin_ts":1791118800}',
            /* legacy: New York local wall clock, summer time */
            '{"user_login":"b","user_lastlogin":"2026-09-30 08:16:00"}',
            /* legacy: New York local wall clock, winter time */
            '{"user_login":"c","user_lastlogin":"2026-01-15 08:16:00"}',
            /* legacy, unreadable date */
            '{"user_login":"d","user_lastlogin":"garbage"}',
            /* legacy, no date at all */
            '{"user_login":"e"}',
            /* a zero timestamp is not trusted over the local string */
            '{"user_login":"f","user_lastlogin":"2026-09-30 08:16:00","user_lastlogin_ts":0}',
        );
        $expected = array(1791118800, 1790770560, 1768482960, false, false, 1790770560);

        foreach ($lines as $i => $line) {
            $this->assertSame($expected[$i], SucuriScanDateTime::loginTimestamp(json_decode($line, true)), $line);
        }
    }

    public function testNewLoginsMatchFailedLoginsWhateverTheOverride()
    {
        $now = 1790868900; /* 2026-10-01 15:35 UTC */
        $GLOBALS['__test_wp_timezone'] = 'Europe/Berlin';

        /* what sucuriscan_set_lastlogin() writes */
        $entry = array(
            'user_lastlogin' => SucuriScanDateTime::format($now, SucuriScanDateTime::MYSQL, wp_timezone()),
            'user_lastlogin_ts' => $now,
        );
        $legacy = array('user_lastlogin' => $entry['user_lastlogin']);

        /* the copy for older readers is site-local, whatever the override */
        $this->override = 'UTC+05.50';
        $this->assertSame('2026-10-01 17:35:00', $entry['user_lastlogin']);

        /* and reads back to the same instant a failed login stores (time()) */
        foreach (array('UTC+00.00', 'UTC-00.00', 'UTC-04.00', 'UTC+05.50') as $override) {
            $this->override = $override;

            $this->assertSame(
                SucuriScan::datetime($now),
                SucuriScan::datetime(SucuriScanDateTime::loginTimestamp($legacy)),
                $override
            );
        }
    }

    public function testMonthsSince()
    {
        $now = 1790868900; /* 2026-10-01 15:35 UTC */

        $this->assertSame(0, SucuriScanDateTime::monthsSince($now - 86400 * 20, $now));
        $this->assertSame(1, SucuriScanDateTime::monthsSince(1788190000, $now)); /* 2026-08-31 */
        $this->assertSame(14, SucuriScanDateTime::monthsSince(1753000000, $now)); /* 2025-07-20 */
    }

    public function testOverrideRejectsTrailingNewline()
    {
        $this->assertNull(SucuriScanDateTime::overrideTimezone("UTC+05.50\n"));
    }

    /**
     * Deleted-post audit details use the GMT date, and the local one for
     * never-published drafts whose GMT date is zero, with the UTC offset.
     */
    public function testPostDatePrefersGmtAndFallsBackForDrafts()
    {
        $ny = new DateTimeZone('America/New_York');
        $method = new ReflectionMethod('SucuriScanHook', 'postDate');
        $method->setAccessible(true);

        Functions\when('get_post_datetime')->alias(function ($post, $field, $source = 'local') use ($ny) {
            if ($source === 'gmt') {
                return $post->published ? new DateTimeImmutable('2026-07-01 14:00:00', new DateTimeZone('UTC')) : false;
            }

            return new DateTimeImmutable('2026-07-01 09:00:00', $ny);
        });

        $this->assertSame('2026-07-01 10:00:00 -04:00', $method->invoke(null, (object) array('published' => true), 'date'));
        $this->assertSame('2026-07-01 09:00:00 -04:00', $method->invoke(null, (object) array('published' => false), 'date'));
    }

    public function testQueueLinesRoundTripWithFractionalOverride()
    {
        $this->override = 'UTC+05.75';
        $logs = SucuriScanAPI::filterAuditLogs(array(
            'output' => array(
                SucuriScanDateTime::queueDatetime('1700000000') . ' admin@example.com : Info: admin, 192.0.2.1; Hello',
            ),
            'total_entries' => 1,
            'from_queue' => '1',
        ));

        $this->assertSame(1700000000, $logs['output_data'][0]['timestamp']);
        $this->assertSame('2023-11-15 03:58:20', $logs['output_data'][0]['datetime']);
    }

    public function testRemoteLinesAreEasternTime()
    {
        $logs = SucuriScanAPI::filterAuditLogs(array(
            'output' => array('2026-07-01 10:00:00 admin@example.com : Info: admin, 192.0.2.1; Hello'),
            'total_entries' => 1,
        ));

        $this->assertSame(1782914400, $logs['output_data'][0]['timestamp']); /* 14:00 UTC */
    }

    public function testUnreadableLogDateStaysBlank()
    {
        $logs = SucuriScanAPI::filterAuditLogs(array(
            'output' => array('garbage date admin@example.com : Info: admin, 192.0.2.1; Hello'),
            'total_entries' => 1,
        ));

        $log = $logs['output_data'][0];

        /* what the audit page renders */
        $this->assertSame('', SucuriScan::datetime($log['timestamp'], 'M d, Y'));
        $this->assertSame('', $log['date']);
    }

    public function testCustomDateRangeIsNotShifted()
    {
        $this->override = 'UTC-10.00';
        $logs = SucuriScanAPI::filterAuditLogs(
            array(
                'output' => array(
                    /* 23:30 Eastern on Jul 1 is 17:30 on Jul 1 at UTC-10 */
                    '2026-07-01 23:30:00 admin@example.com : Info: admin, 192.0.2.1; In range',
                    /* 08:00 Eastern on Jul 2 is 02:00 on Jul 2 at UTC-10 */
                    '2026-07-02 08:00:00 admin@example.com : Info: admin, 192.0.2.1; Out of range',
                ),
                'total_entries' => 2,
            ),
            array('time' => 'custom', 'startDate' => '2026-07-01', 'endDate' => '2026-07-01')
        );

        $this->assertCount(1, $logs['output_data']);
        $this->assertStringContainsString('In range', $logs['output_data'][0]['message']);
    }

    /**
     * Queue lines (UTC) merged into the server's response (US Eastern) used
     * to be parsed as Eastern, which put fresh events 4-5 hours off.
     */
    public function testQueueMergedWithServerLogsKeepsEachTimezone()
    {
        $path = SUCURI_DATA_STORAGE . '/sucuri-auditlogs.php';
        $cache = new SucuriScanCache('auditlogs');
        $cache->add('response_full', array(
            'output' => array('2026-07-01 10:00:00 admin@example.com : Info: admin, 192.0.2.1; From server'),
            'total_entries' => 1,
        ));

        try {
            $method = new ReflectionMethod('SucuriScanAuditLogs', 'getAuditLogData');
            $method->setAccessible(true);
            $data = $method->invoke(null, array());
        } finally {
            @unlink($path);
        }

        $byMessage = array();

        foreach ($data['auditlogs']['output_data'] as $log) {
            $byMessage[$log['message']][] = $log['timestamp'];
        }

        $this->assertGreaterThan(0, $data['queueSize']);
        $this->assertSame(array(1782914400), $byMessage['From server']);

        /* the fixture queue key 1514314767_8652 must come back as 1514314767 */
        $this->assertContains(1514314767, call_user_func_array('array_merge', array_values($byMessage)));
    }
}
