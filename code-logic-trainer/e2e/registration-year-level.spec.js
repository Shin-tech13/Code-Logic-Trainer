import { chromium, devices, expect, test, webkit } from '@playwright/test';

const widths = [320, 360, 390, 430];

async function advanceToYearLevel(page, email) {
    await page.goto('/register');
    await page.locator('#personal_email').fill(email);
    await page.locator('#password').fill('StrongPassword123!');
    await page.locator('#password_confirmation').fill('StrongPassword123!');
    await page.getByRole('button', { name: 'Next' }).click();
    await expect(page.locator('.auth-register-panel--part-two')).toHaveAttribute('aria-hidden', 'false');
    await page.waitForTimeout(900);
}

test('year-level list flows inline on iPhone and Pixel sizes', async ({ page }, testInfo) => {
    test.setTimeout(120_000);
    await page.setViewportSize({ width: 768, height: 900 });
    await advanceToYearLevel(page, 'year-level-desktop@example.test');
    const desktopCombobox = page.getByRole('combobox', { name: 'Year Level' });
    await desktopCombobox.focus();
    await expect(page.getByText('↑ ↓ move')).toBeVisible();
    await page.keyboard.press('ArrowDown');
    const activeOptionLabel = await page.evaluate(() => {
        const activeOptionId = document.querySelector('#year_level').getAttribute('aria-activedescendant');
        return document.getElementById(activeOptionId).textContent.trim();
    });
    expect(activeOptionLabel).toBeTruthy();
    await page.keyboard.press('Enter');
    await expect(desktopCombobox).toHaveValue(activeOptionLabel);
    await expect(desktopCombobox).toBeFocused();

    await desktopCombobox.fill('year 2');
    await expect(page.getByRole('option', { name: '2nd Year' })).toBeVisible();
    await desktopCombobox.press('Enter');
    await expect(desktopCombobox).toHaveValue('2nd Year');

    await desktopCombobox.fill('year 1');
    await page.locator('#name').focus();
    await expect(desktopCombobox).toHaveValue('1st Year');
    const blurredFormValue = await page.evaluate(() => new FormData(document.querySelector('form')).get('year_level'));
    expect(blurredFormValue).toBe('1st Year');

    await desktopCombobox.fill('freshman');
    await desktopCombobox.press('Enter');
    await expect(page.getByRole('alert')).toHaveText('Please enter a year level from 1 to 5.');
    await desktopCombobox.fill('1st 2nd year');
    await desktopCombobox.press('Enter');
    await expect(page.getByRole('alert')).toHaveText('Please enter a year level from 1 to 5.');
    await desktopCombobox.fill('2');
    await expect(page.getByRole('alert')).toBeHidden();

    const presets = [
        { browserType: webkit, device: 'iPhone 16 Pro', id: 'webkit-iphone16' },
        { browserType: chromium, device: 'Pixel 7', id: 'chromium-pixel7' },
    ];

    for (const preset of presets) {
        const browser = await preset.browserType.launch();
        const context = await browser.newContext({ ...devices[preset.device] });
        const mobilePage = await context.newPage();

        try {
            for (const width of widths) {
                await mobilePage.setViewportSize({ width, height: 900 });
                await advanceToYearLevel(mobilePage, `year-level-${preset.id}-${width}@example.test`);

                const input = mobilePage.getByRole('combobox', { name: 'Year Level' });
                const menu = mobilePage.locator('.auth-register-year .auth-searchable-select-menu--inline');
                const listbox = mobilePage.getByRole('listbox', { name: 'Available options' });

                if (width === 390) {
                    await mobilePage.screenshot({
                        path: testInfo.outputPath(`${preset.id}-closed.png`),
                        fullPage: true,
                    });
                }

                await input.click();
                await expect(listbox).toBeVisible();
                await mobilePage.waitForTimeout(250);

                const openLayout = await mobilePage.evaluate(() => {
                    const menuElement = document.querySelector('.auth-searchable-select-menu--inline');
                    const list = menuElement.querySelector('[role="listbox"]');
                    const input = document.querySelector('#year_level');
                    const toggle = document.querySelector('[aria-label="Toggle options"]');
                    const agreement = document.querySelector('.auth-register-agreement');
                    const viewport = document.querySelector('.auth-register-viewport');
                    const listRect = list.getBoundingClientRect();
                    const inputRect = input.getBoundingClientRect();
                    const toggleRect = toggle.getBoundingClientRect();
                    const menuRect = menuElement.getBoundingClientRect();
                    const optionHeights = [...list.querySelectorAll('[role="option"]')]
                        .map(option => option.getBoundingClientRect().height);

                    return {
                        menuPosition: getComputedStyle(menuElement).position,
                        menuTop: menuRect.top,
                        inputBottom: inputRect.bottom,
                        toggleBottom: toggleRect.bottom,
                        listOverflowY: getComputedStyle(list).overflowY,
                        listTop: listRect.top,
                        listBottom: listRect.bottom,
                        viewportHeight: window.innerHeight,
                        agreementTop: agreement.getBoundingClientRect().top,
                        optionHeights,
                        hintDisplay: getComputedStyle(menuElement.querySelector('.auth-searchable-select-keyboard-hint')).display,
                        scrollWidth: document.documentElement.scrollWidth,
                        viewportOverflowX: getComputedStyle(viewport).overflowX,
                        viewportOverflowY: getComputedStyle(viewport).overflowY,
                    };
                });

                expect(openLayout.menuPosition, `${preset.id} ${width}px menu position`).toBe('static');
                expect(openLayout.menuTop, `${preset.id} ${width}px menu should follow the input`).toBeGreaterThanOrEqual(openLayout.inputBottom);
                expect(openLayout.toggleBottom, `${preset.id} ${width}px toggle should stay inside the input`).toBeLessThanOrEqual(openLayout.inputBottom);
                expect(openLayout.listOverflowY, `${preset.id} ${width}px list overflow`).toBe('visible');
                expect(openLayout.listTop, `${preset.id} ${width}px list top`).toBeGreaterThanOrEqual(0);
                expect(openLayout.listBottom, `${preset.id} ${width}px list bottom`).toBeLessThanOrEqual(openLayout.viewportHeight);
                expect(openLayout.listBottom, `${preset.id} ${width}px list should precede agreement`).toBeLessThanOrEqual(openLayout.agreementTop);
                expect(openLayout.optionHeights.every(height => Math.abs(height - 48) <= 1)).toBe(true);
                expect(openLayout.hintDisplay, `${preset.id} ${width}px touch hint`).toBe('none');
                expect(openLayout.scrollWidth, `${preset.id} ${width}px document overflow`).toBeLessThanOrEqual(width);
                expect(openLayout.viewportOverflowX).toBe('clip');
                expect(openLayout.viewportOverflowY).toBe('visible');

                if (width === 390) {
                    await mobilePage.screenshot({
                        path: testInfo.outputPath(`${preset.id}-open.png`),
                        fullPage: true,
                    });

                    await mobilePage.setViewportSize({ width, height: 560 });
                    await mobilePage.waitForTimeout(100);
                    const focusedField = await input.boundingBox();
                    expect(focusedField).not.toBeNull();
                    expect(focusedField.y).toBeGreaterThanOrEqual(0);
                    expect(focusedField.y + focusedField.height).toBeLessThanOrEqual(560);
                    await mobilePage.setViewportSize({ width, height: 900 });
                    await mobilePage.waitForTimeout(100);
                }

                await input.fill('year 2');
                await expect(mobilePage.getByRole('option', { name: '2nd Year' })).toBeVisible();
                await input.press('Enter');
                await expect(input).toHaveValue('2nd Year');
                await expect(input).toBeFocused();

                await input.fill('not-a-year-level');
                await expect(mobilePage.getByRole('status')).toHaveText('No matching year level');
                const unmatchedFormValue = await mobilePage.evaluate(() => new FormData(document.querySelector('form')).getAll('year_level'));
                expect(unmatchedFormValue).toEqual([]);
                await input.press('Enter');
                await expect(mobilePage.getByRole('alert')).toHaveText('Please enter a year level from 1 to 5.');

                await input.fill('2nd');
                await mobilePage.getByRole('option', { name: '2nd Year' }).click();
                await expect(input).toHaveValue('2nd Year');
                await expect(input).toHaveAttribute('aria-expanded', 'false');
                await expect(input).toBeFocused();
                await expect(menu).toBeHidden();
                const submittedValue = await mobilePage.evaluate(() => new FormData(document.querySelector('form')).get('year_level'));
                expect(submittedValue).toBe('2nd Year');
                expect(await mobilePage.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
                await mobilePage.waitForTimeout(350);
                const cardLayout = await mobilePage.evaluate(() => {
                    const card = document.querySelector('.auth-register-form-card');
                    const button = document.querySelector('.auth-register-panel--part-two .auth-register-submit');
                    const viewport = document.querySelector('.auth-register-viewport');
                    const panel = document.querySelector('.auth-register-panel--part-two');
                    const cardRect = card.getBoundingClientRect();
                    const buttonRect = button.getBoundingClientRect();

                    return {
                        gap: cardRect.bottom - buttonRect.bottom - Number.parseFloat(getComputedStyle(card).paddingBottom),
                        viewportHeight: viewport.getBoundingClientRect().height,
                        targetHeight: viewport.style.height,
                        panelHeight: panel.getBoundingClientRect().height,
                        gridRows: getComputedStyle(viewport).gridTemplateRows,
                    };
                });
                expect(Math.abs(cardLayout.gap), `${preset.id} ${width}px active card height: ${JSON.stringify(cardLayout)}`).toBeLessThanOrEqual(2);

                if (width === 390) {
                    await mobilePage.screenshot({
                        path: testInfo.outputPath(`${preset.id}-selected.png`),
                        fullPage: true,
                    });
                }
            }
        } finally {
            await context.close();
            await browser.close();
        }
    }
});
