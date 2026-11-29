import {
    test,
    expect,
    configureHtmlHints,
    countHints,
    fetchHtml,
    getApplicationMode,
    findBlockHint,
    freshUrl,
    getHintComments,
    gotoPage,
    HYVA_THEME,
    PRODUCT,
    PRODUCT_URL,
    requireDeveloperMode,
} from './html-hints';

/**
 * Shared test cases for Luma and Hyva, so both themes are covered with the very same assertions
 */
export function defineHtmlHintsTests(theme: string) {
    const isHyva = theme === HYVA_THEME;

    test.afterEach(async function ({page}) {
        await configureHtmlHints(page, theme, false);
    });

    test('adds balanced block and container hints to the homepage', async function ({page}) {
        await requireDeveloperMode(page);
        await configureHtmlHints(page, theme, true);
        const {html} = await fetchHtml(page, freshUrl('/'));

        const blockNames = [...html.matchAll(/<!-- BLOCK CLASS: [^>]*? \/ BLOCK NAME: (\S*) \/ /g)].map(match => match[1]);
        expect(blockNames.length, 'Number of block hints').toBeGreaterThan(0);
        for (const blockName of new Set(blockNames)) {
            const opening = blockNames.filter(name => name === blockName).length;
            expect(html.split(`<!-- END BLOCK ${blockName} -->`).length - 1, `END BLOCK of ${blockName}`).toBe(opening);
        }

        const containerNames = [...html.matchAll(/<!-- CONTAINER NAME: (\S+) -->/g)].map(match => match[1]);
        expect(containerNames.length, 'Number of container hints').toBeGreaterThan(0);
        for (const containerName of new Set(containerNames)) {
            const opening = containerNames.filter(name => name === containerName).length;
            expect(html.split(`<!-- END CONTAINER NAME: ${containerName} -->`).length - 1, `END CONTAINER NAME of ${containerName}`).toBe(opening);
        }
    });

    test('keeps the doctype first, so the page renders in standards mode', async function ({page}) {
        await configureHtmlHints(page, theme, true);
        const {html} = await fetchHtml(page, freshUrl('/'));
        expect(html.trimStart().slice(0, 15).toLowerCase()).toBe('<!doctype html>');

        await gotoPage(page, '/');
        expect(await page.evaluate(() => document.compatMode)).toBe('CSS1Compat');
    });

    test('only adds hints as real HTML comments', async function ({page}) {
        await requireDeveloperMode(page);
        await configureHtmlHints(page, theme, true);
        await gotoPage(page, '/');

        const hints = await getHintComments(page);
        expect(hints.length).toBeGreaterThan(0);
        expect(countHints(await page.content()), 'Hints outside of HTML comments').toBe(hints.length);
        expect(hints.filter(hint => hint.text.includes('--')), 'Hints containing "--"').toEqual([]);
        expect(await page.locator('body').innerText()).not.toContain('BLOCK CLASS:');
    });

    test('adds the logo block hint with the template of the theme', async function ({page}) {
        await requireDeveloperMode(page);
        await configureHtmlHints(page, theme, true);
        await gotoPage(page, '/');

        const hint = findBlockHint(await getHintComments(page), 'logo');
        expect(hint, 'Hint of block "logo"').toBeDefined();
        expect(hint!['TEMPLATE NAME']).toBe('Magento_Theme::html/header/logo.phtml');
        expect(hint!['TEMPLATE FILE']).toMatch(/\/templates\/html\/header\/logo\.phtml$/);
        if (isHyva) {
            expect(hint!['TEMPLATE FILE']).toMatch(/hyva/i);
        } else {
            expect(hint!['TEMPLATE FILE']).not.toMatch(/hyva/i);
        }
        expect(hint!['MICROSECONDS']).toMatch(/^\d+$/);
        expect(hint!['TIME']).toMatch(/^\d+(\.\d+)?ms$/);
    });

    test('adds the page title hint directly before the product title', async function ({page}) {
        await requireDeveloperMode(page);
        await configureHtmlHints(page, theme, true);
        await gotoPage(page, PRODUCT_URL);

        const hint = findBlockHint(await getHintComments(page), 'page.main.title');
        expect(hint, 'Hint of block "page.main.title"').toBeDefined();
        expect(hint!['TEMPLATE NAME']).toBe('Magento_Theme::html/title.phtml');
        expect(hint!.nextElementText).toContain(PRODUCT.name);
    });

    test('adds hints to containers that only wrap hinted children', async function ({page}) {
        await requireDeveloperMode(page);
        await configureHtmlHints(page, theme, true);
        await gotoPage(page, PRODUCT_URL);

        const hints = await getHintComments(page);
        expect(hints.map(hint => hint.text)).toContain('CONTAINER NAME: content');
        expect(hints.map(hint => hint.text)).toContain('END CONTAINER NAME: content');
    });

    test('does not break the frontend scripts', async function ({page, pageErrors}) {
        await configureHtmlHints(page, theme, true);
        await gotoPage(page, PRODUCT_URL);

        if (isHyva) {
            await expect.poll(() => page.evaluate(() => typeof (window as any).Alpine)).toBe('object');
        } else {
            await expect.poll(() => page.evaluate(() => typeof (window as any).require)).toBe('function');
            await expect(page.locator('#product-addtocart-button')).toBeEnabled();
        }

        expect(pageErrors).toEqual([]);
    });

    test('bypasses the full page cache while hints are enabled', async function ({page}) {
        await requireDeveloperMode(page);
        await configureHtmlHints(page, theme, true);
        const url = freshUrl('/');
        await fetchHtml(page, url);

        const {response, html} = await fetchHtml(page, url);
        expect(countHints(html)).toBeGreaterThan(0);
        expect(response.headers()['x-magento-cache-debug'] ?? '').not.toBe('HIT');
    });

    test('adds no hints while disabled, even when the page was hinted before', async function ({page}) {
        await requireDeveloperMode(page);
        await configureHtmlHints(page, theme, true);
        const url = freshUrl('/');
        expect(countHints((await fetchHtml(page, url)).html)).toBeGreaterThan(0);

        await configureHtmlHints(page, theme, false);
        expect(countHints((await fetchHtml(page, url)).html)).toBe(0);

        const {response, html} = await fetchHtml(page, url);
        expect(countHints(html)).toBe(0);
        const cacheDebug = response.headers()['x-magento-cache-debug'];
        if (cacheDebug !== undefined) {
            expect(cacheDebug, 'Full page cache is used again').toBe('HIT');
        }
    });

    test('adds no hints outside developer mode', async function ({page}) {
        const mode = await getApplicationMode(page);
        test.skip(mode === 'developer', 'Only applies outside developer mode');
        await configureHtmlHints(page, theme, true);

        for (const path of ['/', PRODUCT_URL]) {
            const {html} = await fetchHtml(page, freshUrl(path));
            expect(html).toContain('</html>');
            expect(countHints(html), `Hints on ${path} in ${mode} mode`).toBe(0);
        }
    });

    test('adds no hints to AJAX requests', async function ({page}) {
        await configureHtmlHints(page, theme, true);
        const {html} = await fetchHtml(page, freshUrl('/'), {'X-Requested-With': 'XMLHttpRequest'});

        expect(html).toContain('</html>');
        expect(countHints(html)).toBe(0);
    });
}
