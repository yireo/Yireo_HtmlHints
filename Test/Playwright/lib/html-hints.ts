import {test as baseTest, expect, APIResponse, Page} from '@playwright/test';

export const LUMA_THEME = 'Magento/luma';
export const HYVA_THEME = 'Hyva/default-csp';

export const PRODUCT = {sku: 'yireo-html-hints-product', name: 'Yireo HTML Hints Product'};
export const PRODUCT_URL = '/' + PRODUCT.sku + '.html';

export const HINT_PATTERN = /<!-- (BLOCK CLASS: |CONTAINER NAME: |END BLOCK |END CONTAINER NAME: )/;

export type HintComment = {
    text: string;
    nextElementText: string;
};

const token = () => process.env.TEST_TOKEN;

/**
 * Toggle the hints for the given theme via the Loki_FunctionalTests configure endpoint
 *
 * The endpoint resets the theme to Magento/luma when `theme` is missing, so the theme is passed with every call. It
 * also cleans the full page cache and the block HTML cache, so no output of earlier tests is served.
 */
export async function configureHtmlHints(page: Page, theme: string, enabled: boolean) {
    const response = await page.request.post('/loki_functional_tests/index/configure?token=' + token(), {
        form: {
            config: JSON.stringify({
                theme,
                product: PRODUCT,
                config: {'dev/html_hints/enabled': enabled ? 1 : 0},
            }),
        },
    });

    const body = await response.text();
    let data: any;
    try {
        data = JSON.parse(body);
    } catch (error) {
        throw new Error(`Configure endpoint returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    if (data.error) {
        throw new Error('Configure error: ' + data.error);
    }

    const themeErrors: string[] = data.result?.theme?.errors ?? [];
    baseTest.skip(themeErrors.some(error => error.includes('not found')), `Theme "${theme}" is not installed`);
    expect(themeErrors, 'Configure theme errors').toEqual([]);
    expect(data.result?.product?.errors ?? [], 'Configure product errors').toEqual([]);
}

/**
 * Return the application mode, exposed by the fixture module Yireo_HtmlHintsTestFixture
 */
export async function getApplicationMode(page: Page): Promise<string> {
    const response = await page.request.get('/html_hints_test/index/mode');
    expect(response.ok(), 'Fixture module Yireo_HtmlHintsTestFixture is installed').toBeTruthy();

    return (await response.json()).mode;
}

/**
 * Skip the current test unless Magento runs in developer mode, because hints are only added in developer mode
 */
export async function requireDeveloperMode(page: Page) {
    const mode = await getApplicationMode(page);
    baseTest.skip(mode !== 'developer', `Hints are only added in developer mode, not in ${mode} mode`);
}

/**
 * Return a URL that is not served from the full page cache of earlier tests
 */
export function freshUrl(path: string): string {
    return path + (path.includes('?') ? '&' : '?') + 'html_hints=' + Date.now() + Math.random().toString(36).slice(2);
}

export async function gotoPage(page: Page, path: string) {
    const response = await page.goto(freshUrl(path));
    expect(response?.status(), 'Status of ' + path).toBe(200);
    await page.waitForLoadState('load');
}

export async function fetchHtml(page: Page, url: string, headers: Record<string, string> = {}): Promise<{response: APIResponse, html: string}> {
    const response = await page.request.get(url, {headers});
    expect(response.status(), 'Status of ' + url).toBe(200);

    return {response, html: await response.text()};
}

export function countHints(html: string): number {
    return (html.match(new RegExp(HINT_PATTERN.source, 'g')) ?? []).length;
}

/**
 * Return all hint comments in the DOM, including those in the content of template elements
 */
export async function getHintComments(page: Page): Promise<HintComment[]> {
    return page.evaluate(() => {
        const hints: {text: string, nextElementText: string}[] = [];
        const roots: Node[] = [document];
        while (roots.length > 0) {
            const root = roots.shift() as Node;
            const walker = document.createTreeWalker(root, NodeFilter.SHOW_COMMENT | NodeFilter.SHOW_ELEMENT);
            for (let node = walker.nextNode(); node; node = walker.nextNode()) {
                if (node instanceof HTMLTemplateElement) {
                    roots.push(node.content);
                    continue;
                }

                if (node.nodeType !== Node.COMMENT_NODE) {
                    continue;
                }

                const text = (node.nodeValue ?? '').trim();
                if (!/^(BLOCK CLASS: |CONTAINER NAME: |END BLOCK( |$)|END CONTAINER NAME: )/.test(text)) {
                    continue;
                }

                let next = node.nextSibling;
                while (next && next.nodeType !== Node.ELEMENT_NODE) {
                    next = next.nextSibling;
                }

                hints.push({text, nextElementText: next ? (next as HTMLElement).textContent ?? '' : ''});
            }
        }

        return hints;
    });
}

/**
 * Return the details of the opening hint of the given block
 */
export function findBlockHint(hints: HintComment[], blockName: string): (HintComment & Record<string, string>) | undefined {
    const hint = hints.find(hint => hint.text.startsWith('BLOCK CLASS: ') && hint.text.includes(` / BLOCK NAME: ${blockName} / `));
    if (!hint) {
        return undefined;
    }

    const details: Record<string, string> = {};
    for (const part of hint.text.split(' / ')) {
        const separator = part.indexOf(': ');
        details[part.slice(0, separator)] = part.slice(separator + 2);
    }

    return {...hint, ...details};
}

export const test = baseTest.extend<{pageErrors: string[]}>({
    pageErrors: async ({page}, use) => {
        const pageErrors: string[] = [];
        page.on('pageerror', error => pageErrors.push(error.message));
        await use(pageErrors);
    },
});

export {expect};
