<?php

/**
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Forms;

use EnergyCRM\Domain\Forms\FormTemplates;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FormTemplatesTest extends TestCase
{
    private static function formsDir(): string
    {
        return dirname(__DIR__, 4) . '/assets/forms';
    }

    public function testTheProviderIsWhateverPrecedesTheFirstUnderscore(): void
    {
        self::assertSame('protergia', FormTemplates::provider('protergia_oik_sure12'));
        self::assertSame('nrg', FormTemplates::provider('nrg_he_biz'));
        self::assertSame('orizon', FormTemplates::provider('orizon_mobile'));
    }

    /**
     * Το αποτέλεσμα γίνεται κομμάτι διαδρομής αρχείου. Κάτι που δεν μοιάζει
     * με κλειδί εντύπου δεν πρέπει να βγάζει ΚΑΝΕΝΑ φάκελο.
     */
    public function testAnythingThatIsNotAKeyHasNoFolder(): void
    {
        foreach (['', 'protergia', '../etc_passwd', 'a/b_c', 'Protergia_he', '_he', 'protergia_'] as $bad) {
            self::assertSame('', FormTemplates::provider($bad), $bad);
        }
    }

    public function testPathsLandInTheProvidersFolder(): void
    {
        self::assertSame('/x/forms/volton/volton_he.json', FormTemplates::mapPath('/x/forms/', 'volton_he'));
        self::assertSame('/x/forms/volton/volton_he-2.jpg', FormTemplates::pagePath('/x/forms', 'volton_he', 2));
    }

    /**
     * Ενα αρχείο ξεχασμένο στη ρίζα του assets/forms/ δεν το βρίσκει πια η
     * εκτύπωση -- το έντυπο θα «έλειπε» ενώ κάθεται στον δίσκο.
     */
    public function testNothingIsLeftLooseAtTheTop(): void
    {
        $loose = array_merge(glob(self::formsDir() . '/*.json') ?: [], glob(self::formsDir() . '/*.jpg') ?: []);

        self::assertSame([], $loose);
    }

    /** @return list<array{string}> */
    public static function folders(): array
    {
        $out = [];

        foreach (glob(self::formsDir() . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $out[] = [basename($dir)];
        }

        return $out;
    }

    /**
     * Κάθε αρχείο στον φάκελο του ΣΩΣΤΟΥ παρόχου. Ενα volton_he.json μέσα
     * στο protergia/ δεν θα τυπωνόταν ποτέ.
     */
    #[DataProvider('folders')]
    public function testEveryFileSitsInItsOwnProvidersFolder(string $folder): void
    {
        foreach (glob(self::formsDir() . '/' . $folder . '/*') ?: [] as $path) {
            $key = (string) preg_replace('/-\d+\.jpg$|\.json$/', '', basename($path));

            self::assertSame($folder, FormTemplates::provider($key), basename($path));
        }
    }

    /**
     * Κάθε χάρτης με το υπόβαθρο της σελ. 1 δίπλα του -- αλλιώς το
     * `ECRM_FormFill::load_map()` απαντά «λείπει το αρχείο προτύπου».
     */
    public function testEveryMapHasItsFirstPage(): void
    {
        $keys = FormTemplates::keys(self::formsDir());

        self::assertNotEmpty($keys);

        foreach ($keys as $key) {
            self::assertFileExists(FormTemplates::pagePath(self::formsDir(), $key, 1));
        }
    }

    /**
     * (322) Το `tail`: κοινές σελίδες μετά τις δικές του, μόνο του ίδιου
     * παρόχου -- ποτέ διαδρομή έξω από τον φάκελο ή το ίδιο το έντυπο.
     */
    public function testATailIsOnlyAnotherSetOfTheSameProvider(): void
    {
        self::assertSame('protergia_gos_x', FormTemplates::tail('protergia_a', ['tail' => 'protergia_gos_x']));
        self::assertSame('', FormTemplates::tail('protergia_a', ['tail' => 'volton_gos']));
        self::assertSame('', FormTemplates::tail('protergia_a', ['tail' => '../protergia_x']));
        self::assertSame('', FormTemplates::tail('protergia_a', ['tail' => 'protergia_a']));
        self::assertSame('', FormTemplates::tail('protergia_a', ['tail' => ['protergia_x']]));
        self::assertSame('', FormTemplates::tail('protergia_a', []));
    }

    public function testATailFollowsTheOwnPagesNumberedOn(): void
    {
        $dir   = self::formsDir();
        $pages = FormTemplates::pagePaths($dir, 'protergia_pic_b_s1', ['tail' => 'protergia_gos_pic_b']);

        self::assertCount(8, $pages);
        self::assertSame(FormTemplates::pagePath($dir, 'protergia_pic_b_s1', 4), $pages[3]);
        self::assertSame(FormTemplates::pagePath($dir, 'protergia_gos_pic_b', 1), $pages[4]);
        self::assertCount(4, FormTemplates::pagePaths($dir, 'protergia_pic_b_s1', []));
    }

    /**
     * (323) Κάθε σελίδα με το δικό της χαρτί: οι δικές του από `page_w`/
     * `page_h`, του `tail` από `tail_w`/`tail_h` -- κι όπου αυτά λείπουν ή
     * είναι άκυρα, ίδιο χαρτί με τις δικές του, όπως ως τώρα.
     */
    public function testEachPageCarriesItsOwnPaperSize(): void
    {
        $dir = self::formsDir();
        $tail = 'protergia_gos_pic_b';
        $map  = ['page_w' => 210.0, 'page_h' => 330.1, 'tail' => $tail, 'tail_w' => 210, 'tail_h' => 297];

        $pages = FormTemplates::pages($dir, 'protergia_pic_b_s1', $map);
        self::assertCount(8, $pages);
        $own = FormTemplates::pagePath($dir, 'protergia_pic_b_s1', 4);
        self::assertSame(['path' => $own, 'w' => 210.0, 'h' => 330.1], $pages[3]);
        $first = FormTemplates::pagePath($dir, $tail, 1);
        self::assertSame(['path' => $first, 'w' => 210.0, 'h' => 297.0], $pages[4]);

        $same = FormTemplates::pages($dir, 'protergia_pic_b_s1', ['tail' => $tail, 'tail_h' => '297']);
        self::assertSame(297.0, $same[7]['h']);
        self::assertSame(210.0, $same[7]['w']);

        $bad = FormTemplates::pages($dir, 'protergia_pic_b_s1', ['page_h' => 300.0, 'tail' => $tail, 'tail_h' => -1]);
        self::assertSame(300.0, $bad[7]['h']);
    }

    /**
     * Τα έντυπα που τυπώνονται σήμερα, ονομαστικά -- λίστα παραγόμενη από
     * τον δίσκο θα συμφωνούσε με ό,τι βρει, ακόμα κι αν η μετακίνηση
     * «έχασε» ένα.
     */
    public function testEveryKnownTemplateIsFound(): void
    {
        $keys = FormTemplates::keys(self::formsDir());

        foreach (
            [
                'elpedison_he', 'enerwave_fa', 'enerwave_he', 'nrg_fa', 'nrg_he', 'nrg_he_biz',
                'orizon_combo', 'orizon_family', 'orizon_mobile', 'orizon_portability',
                'protergia_epag_seasonal', 'protergia_epag_simple2', 'protergia_epag_sure12',
                'protergia_fa', 'protergia_fa_single', 'protergia_fa_sure', 'protergia_he', 'protergia_he_biz',
                // (321) Αέριο Protergia, Οκτώβριος 2026.
                'protergia_fa_oik_standard', 'protergia_fa_oik_flex',
                'protergia_fa_epag_standard', 'protergia_fa_epag_flex',
                'protergia_oik_bright', 'protergia_oik_lite2', 'protergia_oik_sure12', 'protergia_oik_sure18',
                // (322) Επαγγελματικά ρεύματος Protergia, Οκτώβριος 2026.
                'protergia_epag1_balance_12m', 'protergia_epag1_standard2', 'protergia_epag1_dynamic_one',
                'protergia_epag1_special', 'protergia_epag2_power2', 'protergia_epag2_standard2',
                'protergia_epag2_simple2', 'protergia_epag2_dynamic_one', 'protergia_epag2_special',
                'protergia_epag3_sure12m_2', 'protergia_epag3_standard2', 'protergia_epag3_simple2',
                'protergia_epag3_special',
                'protergia_pic_b_s1', 'protergia_pic_b_s2', 'protergia_pic_b_s3',
                'protergia_pic_b_m1', 'protergia_pic_b_m2', 'protergia_pic_b_m3',
                'protergia_pic_b_l1', 'protergia_pic_b_l2', 'protergia_pic_b_l3',
                // (325) Οικιακά ρεύματος Protergia, αποστολή 29/10/2026.
                'protergia_oik_sure4_12m', 'protergia_oik_balance_12m', 'protergia_oik_standard2',
                'protergia_oik_special', 'protergia_oik_student_plan', 'protergia_oik_dynamic_one',
                'protergia_oik_picasso_s1', 'protergia_oik_picasso_s2', 'protergia_oik_picasso_s3',
                'protergia_oik_picasso_m1', 'protergia_oik_picasso_m2', 'protergia_oik_picasso_m3',
                'protergia_oik_picasso_l1', 'protergia_oik_picasso_l2', 'protergia_oik_picasso_l3',
                // (371) Νέες εκδόσεις Protergia, 11/2026.
                'protergia_oik_sure5_12m', 'protergia_oik_balance2_12m', 'protergia_epag1_balance2_12m',
                'protergia_epag1_sure_24m',
                'volton_fa', 'volton_he', 'zenith_he',
            ] as $key
        ) {
            self::assertContains($key, $keys);
        }
    }
}
