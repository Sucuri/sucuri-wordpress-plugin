<?php declare(strict_types=1);

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * Remote data rendered through templates must never be re-scanned for
 * pseudo-variables: a "%%%SUCURI.X%%%" carried in one value
 * used to pull the next value in unescaped.
 */
final class TemplateInjectionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        Functions\when('__')->returnArg();
        Functions\when('get_option')->justReturn(false);
        Functions\when('get_site_option')->justReturn(false);
        Functions\when('get_site_url')->justReturn('https://example.com');
        Functions\when('wp_cache_get')->justReturn(false);
        Functions\when('wp_cache_set')->justReturn(true);
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function testAuditTrailFieldCannotPullAnotherFieldInRaw()
    {
        $html = SucuriScanFirewall::auditlogsEntries(array(array(
            'is_usable' => true,
            'http_referer' => 'http://x/?c=%%%SUCURI.AccessLog.HttpUserAgent%%%',
            'http_user_agent' => 'UA <img src=x onerror=alert(1)>',
        )));

        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('UA &lt;img src=x onerror=alert(1)&gt;', $html);
        $this->assertStringContainsString('http://x/?c=%%%SUCURI.AccessLog.HttpUserAgent%%%', $html);
    }

    public function testValuesAreNeverRescannedOrTranslated()
    {
        $method = (new ReflectionClass('SucuriScanTemplate'))->getMethod('replacePseudoVars');
        $method->setAccessible(true);

        $out = $method->invoke(null, '%%SUCURI.A%%|%%%SUCURI.B%%%|%%SUCURI.B%%', array(
            'A' => '%%%SUCURI.B%%% {{x}}',
            'B' => '<b>',
        ));

        $this->assertSame('%%%SUCURI.B%%% {{x}}|<b>|&lt;b&gt;', $out);
    }
}
