<?php

/**
 * (525) Με οδό και πόλη συμπληρωμένες, το βήμα 4 έλεγε «Συμπλήρωσε διεύθυνση»
 * ενώ έλειπε μόνο ο νομός, και ο πωλητής έψαχνε λάθος πεδίο.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ReviewNamesTheMissingRegionTest extends TestCase
{
    public function testTheReviewAsksForTheRegionWhenOnlyThatIsMissing(): void
    {
        $js = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/ecrm-form.js');

        self::assertStringContainsString(
            "readField('street') && readField('city') ? 'Συμπλήρωσε νομό' : 'Συμπλήρωσε διεύθυνση'",
            $js
        );
        self::assertStringContainsString("sigPaperLine('Διεύθυνση', addr, ok.address, addrFix, 3)", $js);
    }
}
