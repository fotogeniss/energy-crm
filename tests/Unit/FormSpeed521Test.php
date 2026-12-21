<?php

/**
 * (521) Έντυπα με ηλεκτρονική υπογραφή: η πινελιά χοντραίνει μόνο όπου έχει
 * μελάνι και μία φορά ανά έντυπο. Το κουμπί του βοηθού δεν πέφτει στα φίλτρα.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit;

use EnergyCRM\Infrastructure\SignatureInk;
use PHPUnit\Framework\TestCase;

final class FormSpeed521Test extends TestCase
{
    /** Μελάνι και κολλητά στις άκρες: το κόψιμο δεν χάνει ούτε pixel. */
    public function testTheThickLineIsTheSameAsCopyingTheWholeImage(): void
    {
        if (! function_exists('imagecreatetruecolor')) {
            self::markTestSkipped('Χωρίς GD.');
        }

        foreach ([[30, 12, 70, 25], [1, 12, 98, 25], [40, 0, 60, 39]] as [$x1, $y1, $x2, $y2]) {
            $im = $this->blank();
            imageline($im, $x1, $y1, $x2, $y2, (int) imagecolorallocatealpha($im, 10, 20, 30, 40));
            $src = tempnam(sys_get_temp_dir(), 'ink') . '.png';
            imagepng($im, $src);

            $out  = (string) SignatureInk::thicken($src, 4);
            $got  = imagecreatefrompng($out);
            $want = $this->blank();

            foreach ([...SignatureInk::offsets(4), [0, 0]] as [$dx, $dy]) {
                imagecopy(
                    $want,
                    $im,
                    max(0, $dx),
                    max(0, $dy),
                    max(0, -$dx),
                    max(0, -$dy),
                    100 - abs($dx),
                    40 - abs($dy)
                );
            }

            if ($got === false) {
                self::fail('GD: δεν διαβάστηκε η χοντρή υπογραφή.');
            }

            for ($y = 0; $y < 40; $y++) {
                for ($x = 0; $x < 100; $x++) {
                    self::assertSame(imagecolorat($want, $x, $y), imagecolorat($got, $x, $y), $x . ',' . $y);
                }
            }

            @unlink($src);
            @unlink($out);
        }
    }

    public function testAnEmptySignatureDoesNotBreakTheForm(): void
    {
        if (! function_exists('imagecreatetruecolor')) {
            self::markTestSkipped('Χωρίς GD.');
        }

        $src = tempnam(sys_get_temp_dir(), 'ink') . '.png';
        imagepng($this->blank(), $src);
        $out = SignatureInk::thicken($src, 3);

        self::assertNotNull($out);

        @unlink($src);
        @unlink((string) $out);
    }

    public function testTheSignatureIsThickenedOncePerForm(): void
    {
        $code = (string) file_get_contents(dirname(__DIR__, 2) . '/includes/class-ecrm-formfill.php');

        self::assertSame(1, substr_count($code, 'SignatureInk::thicken('));
        self::assertStringContainsString('array_key_exists( $ink_key, $ink_tmp )', $code);
    }

    public function testTheAssistantButtonStepsAsideForTheFilters(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/ecrm-signature.css');

        self::assertStringContainsString(
            ':has(.ecrm-view.is-active .sig-cfp:not([hidden])) .ecrm-litsa__fab { display: none; }',
            $css
        );
    }

    private function blank(): \GdImage
    {
        $im = imagecreatetruecolor(100, 40);

        if ($im === false) {
            self::fail('GD: δεν φτιάχτηκε εικόνα.');
        }

        imagealphablending($im, false);
        imagefill($im, 0, 0, (int) imagecolorallocatealpha($im, 0, 0, 0, 127));
        imagealphablending($im, true);
        imagesavealpha($im, true);

        return $im;
    }
}
