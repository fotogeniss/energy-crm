<?php

/**
 * (528) Η ανάγνωση εγγράφων κοβόταν στα 30 δευτερόλεπτα και ο πωλητής διάβαζε
 * «cURL error 28». Μένει κάτω από τα 60, όπου κόβει ο web server.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Infrastructure;

use ECRM_Extractor;
use PHPUnit\Framework\TestCase;

final class ExtractorTimeoutTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (! defined('ABSPATH')) {
            define('ABSPATH', sys_get_temp_dir() . '/');
        }

        require_once dirname(__DIR__, 3) . '/includes/class-ecrm-extractor.php';
    }

    public function testEveryReadingUsesTheSharedTimeoutBelowTheWebServers(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 3) . '/includes/class-ecrm-extractor.php');

        self::assertSame(3, substr_count($source, "'timeout' => self::TIMEOUT,"));
        self::assertSame(0, preg_match("/'timeout' => \d/", $source));
        self::assertGreaterThan(30, ECRM_Extractor::TIMEOUT);
        self::assertLessThan(60, ECRM_Extractor::TIMEOUT);
    }

    public function testATimeoutIsExplainedAndOtherErrorsKeepTheirText(): void
    {
        $late = ECRM_Extractor::connection_error('cURL error 28: Operation timed out after 50001 milliseconds');

        self::assertStringContainsString('50 δευτερόλεπτα', $late);
        self::assertStringNotContainsString('cURL', $late);
        self::assertSame(
            'Σφάλμα σύνδεσης: cURL error 6: Could not resolve host',
            ECRM_Extractor::connection_error('cURL error 6: Could not resolve host')
        );
    }
}
