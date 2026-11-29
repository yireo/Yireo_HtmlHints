import {test, HYVA_THEME} from '@yireo-html-hints/html-hints';
import {defineHtmlHintsTests} from '@yireo-html-hints/html-hints-tests';

/**
 * Hyva variant of html-hints-test.spec.ts
 */

test.describe('HTML hints (Hyva)', function () {
    defineHtmlHintsTests(HYVA_THEME);
});
