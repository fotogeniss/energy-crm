<?php

/**
 * (522) Τα εργαλεία του tools/ τρέχουν μόνο από γραμμή εντολών. Στις 21/12/2026
 * βρέθηκαν ανεβασμένα στο live, και ένα άδειαζε πελάτες και αιτήσεις χωρίς
 * κανέναν έλεγχο.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ToolsRunOnlyFromTheCommandLineTest extends TestCase
{
    public function testEveryToolStopsBeforeDoingAnythingInABrowser(): void
    {
        $files = (array) glob(dirname(__DIR__, 2) . '/tools/*.php');

        self::assertNotEmpty($files);

        foreach ($files as $file) {
            $code = '';

            foreach (token_get_all((string) file_get_contents((string) $file)) as $token) {
                if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT, T_WHITESPACE], true)) {
                    continue;
                }

                $code .= is_array($token) ? trim($token[1]) : $token;
            }

            self::assertMatchesRegularExpression(
                '/^<\?php(declare\(strict_types=1\);)?if\(PHP_SAPI!==\'cli\'\)\{http_response_code\(404\);exit;\}/',
                $code,
                basename((string) $file) . ': ο έλεγχος PHP_SAPI πρέπει να είναι η πρώτη εντολή.'
            );
        }
    }

    public function testTheToolThatEmptiesTheCustomersIsGone(): void
    {
        self::assertFileDoesNotExist(dirname(__DIR__, 2) . '/tools/wipe-test-data.php');
        self::assertFileDoesNotExist(dirname(__DIR__, 2) . '/tools/run-wipe.php');
    }
}
