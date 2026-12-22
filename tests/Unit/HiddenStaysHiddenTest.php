<?php

/**
 * (525) Ένα `display` στην κλάση κερδίζει το `hidden` του browser: η υπόδειξη
 * «Για ΟΕ, ΕΕ…» φαινόταν και στα οικιακά, και το σύνολο του Fiber σε αίτηση
 * ρεύματος. Έχει ξαναγίνει πέντε φορές, οπότε το κοιτά τεστ για όλη τη σήμανση.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class HiddenStaysHiddenTest extends TestCase
{
    public function testEveryClassThatSetsDisplayYieldsToTheHiddenAttribute(): void
    {
        $root = dirname(__DIR__, 2);
        $css  = '';

        foreach (glob($root . '/public/assets/*.css') ?: [] as $file) {
            $css .= (string) file_get_contents($file);
        }

        $css    = (string) preg_replace('#/\*.*?\*/#s', '', $css);
        $markup = (string) file_get_contents($root . '/public/class-ecrm-shortcodes.php');

        preg_match_all('/<[a-z0-9]+\b[^<>]*\shidden(?=[\s>])[^<>]*>/', $markup, $tags);
        self::assertGreaterThan(20, count($tags[0]), 'Η αναζήτηση δεν βρίσκει πια τη σήμανση.');

        $broken = [];

        foreach ($tags[0] as $tag) {
            preg_match('/\sclass="([^"]*)"/', $tag, $class);

            foreach (preg_split('/\s+/', trim($class[1] ?? '')) ?: [] as $name) {
                if (preg_match('/^[a-z][\w-]*$/', $name) !== 1) {
                    continue;
                }

                // Κανόνας στη νέα εμφάνιση θέλει και το [hidden] του εκεί: ο
                // απλός `.x[hidden]` έχει μικρότερη ειδικότητα και χάνει.
                foreach (['', '.ecrm-app[data-ui="signature"] '] as $prefix) {
                    $selector = $prefix . '.' . $name;
                    $shows    = '/(?:^|[},])\s*' . preg_quote($selector, '/')
                        . '\s*(?:,[^{}]*)?\{[^}]*\bdisplay\s*:\s*(?!none)/m';

                    if (preg_match($shows, $css) === 1 && ! str_contains($css, $selector . '[hidden]')) {
                        $broken[$selector] = $tag;
                    }
                }
            }
        }

        self::assertSame([], $broken);
    }
}
