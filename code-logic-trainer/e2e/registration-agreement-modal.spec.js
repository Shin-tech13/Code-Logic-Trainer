import { chromium, devices, expect, test, webkit } from '@playwright/test';

const widths = [320, 360, 390, 430, 768];
const registerUrl = 'http://127.0.0.1:8000/register';

async function enterStepTwo(page, email) {
    await page.goto('/register');
    await page.locator('#personal_email').fill(email);
    await page.locator('#password').fill('StrongPassword123!');
    await page.locator('#password_confirmation').fill('StrongPassword123!');
    await page.getByRole('button', { name: 'Next' }).click();
    await expect(page.locator('.auth-register-panel--part-two')).toHaveAttribute('aria-hidden', 'false');
    await page.waitForTimeout(900);
}

async function openYearLevel(page, value) {
    await page.locator('#year_level').click();
    await page.getByRole('option', { name: value }).click();
}

test('agreement modal preserves registration state and requires reading to the end', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 500 });
    await enterStepTwo(page, 'agreement-modal-flow@example.test');
    await page.locator('#name').fill('Modal Flow Student');
    await page.locator('#student_id').fill('MODAL-320');
    await openYearLevel(page, '3rd Year');

    const checkbox = page.locator('#terms');
    const policyLink = page.getByRole('link', { name: 'User Agreement & Academic Integrity Policy' });
    const dialog = page.getByRole('dialog', { name: 'User Agreement & Academic Integrity Policy' });
    const scrollArea = page.locator('.auth-agreement-scroll');
    const agreeButton = dialog.getByRole('button', { name: 'I agree' });

    await policyLink.click();
    await expect(dialog).toBeVisible();
    await expect(page).toHaveURL(/\/register$/);
    await expect(checkbox).not.toBeChecked();
    await expect(scrollArea).toBeFocused();
    await expect(dialog).toHaveAttribute('aria-modal', 'true');
    await expect(dialog).toHaveAttribute('aria-labelledby', 'registration-agreement-title');
    await expect(page.locator('body')).toHaveCSS('overflow', 'hidden');

    const scrollMetrics = await scrollArea.evaluate(element => ({
        scrollHeight: element.scrollHeight,
        clientHeight: element.clientHeight,
    }));
    expect(scrollMetrics.scrollHeight).toBeGreaterThan(scrollMetrics.clientHeight);
    await expect(agreeButton).toBeDisabled();
    await expect(dialog.getByText('Scroll to the end to continue')).toBeVisible();

    for (let tab = 0; tab < 5; tab += 1) {
        await page.keyboard.press('Tab');
        expect(await dialog.evaluate((element) => element.contains(document.activeElement))).toBe(true);
    }

    await scrollArea.evaluate(element => {
        element.scrollTop = element.scrollHeight;
    });
    await expect(agreeButton).toBeEnabled();
    await agreeButton.click();
    await expect(dialog).toBeHidden();
    await expect(checkbox).toBeChecked();
    await expect(checkbox).toBeFocused();
    await expect(page.locator('body')).not.toHaveCSS('overflow', 'hidden');
    await expect(page.locator('#name')).toHaveValue('Modal Flow Student');
    await expect(page.locator('#student_id')).toHaveValue('MODAL-320');
    await expect(page.locator('#year_level')).toHaveValue('3rd Year');

    await checkbox.click();
    await expect(checkbox).not.toBeChecked();
    await expect(dialog).toBeHidden();

    await checkbox.click();
    await expect(dialog).toBeVisible();
    await dialog.getByRole('button', { name: 'Close agreement' }).click();
    await expect(dialog).toBeHidden();
    await expect(checkbox).not.toBeChecked();
    await expect(checkbox).toBeFocused();

    await policyLink.click();
    await expect(dialog).toBeVisible();
    await dialog.click({ position: { x: 8, y: 8 } });
    await expect(dialog).toBeHidden();
    await expect(checkbox).not.toBeChecked();

    await policyLink.click();
    await expect(dialog).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(checkbox).not.toBeChecked();
    await expect(policyLink).toBeFocused();

    await page.getByRole('button', { name: 'Back to step 1' }).click();
    await page.waitForTimeout(700);
    await expect(page.locator('#personal_email')).toHaveValue('agreement-modal-flow@example.test');
    await expect(page.locator('#password')).toHaveValue('StrongPassword123!');
    await expect(page.locator('#password_confirmation')).toHaveValue('StrongPassword123!');
});

test('agreement modal stays within iPhone and Pixel viewports', async () => {
    test.setTimeout(120_000);

    const presets = [
        { browserType: webkit, device: 'iPhone 16 Pro', id: 'webkit-iphone16' },
        { browserType: chromium, device: 'Pixel 7', id: 'chromium-pixel7' },
    ];

    for (const preset of presets) {
        const browser = await preset.browserType.launch();
        const context = await browser.newContext({ ...devices[preset.device] });
        const page = await context.newPage();

        try {
            for (const [index, width] of widths.entries()) {
                await page.setViewportSize({ width, height: 900 });
                await enterStepTwo(page, `agreement-modal-${preset.id}-${width}@example.test`);
                if (width === 768) await page.emulateMedia({ reducedMotion: 'reduce' });

                const checkbox = page.locator('#terms');
                const link = page.getByRole('link', { name: 'User Agreement & Academic Integrity Policy' });
                const trigger = index % 2 === 0 ? checkbox : link;
                const dialog = page.getByRole('dialog', { name: 'User Agreement & Academic Integrity Policy' });

                await trigger.click();
                await expect(dialog).toBeVisible();
                await expect(dialog).toHaveClass(/auth-agreement-dialog--visible/);
                await expect.poll(() => dialog.locator('.auth-agreement-panel').evaluate(
                    element => element.getBoundingClientRect().bottom,
                )).toBeLessThanOrEqual(901);
                await expect(page).toHaveURL(/\/register$/);
                await expect(checkbox).not.toBeChecked();

                const layout = await page.evaluate(() => {
                    const dialogElement = document.querySelector('#registration-agreement-dialog');
                    const panel = dialogElement.querySelector('.auth-agreement-panel');
                    const agree = dialogElement.querySelector('.auth-agreement-agree');
                    const close = dialogElement.querySelector('.auth-agreement-close');
                    const dialogRect = dialogElement.getBoundingClientRect();
                    const panelRect = panel.getBoundingClientRect();

                    return {
                        dialogRole: dialogElement.getAttribute('role'),
                        ariaModal: dialogElement.getAttribute('aria-modal'),
                        panelTop: panelRect.top,
                        panelBottom: panelRect.bottom,
                        panelLeft: panelRect.left,
                        panelRight: panelRect.right,
                        viewportHeight: window.innerHeight,
                        viewportWidth: window.innerWidth,
                        scrollY: window.scrollY,
                        dialogPosition: getComputedStyle(dialogElement).position,
                        dialogTop: getComputedStyle(dialogElement).top,
                        dialogHeight: getComputedStyle(dialogElement).height,
                        dialogRectBottom: dialogRect.bottom,
                        agreeHeight: agree.getBoundingClientRect().height,
                        closeHeight: close.getBoundingClientRect().height,
                        documentWidth: document.documentElement.scrollWidth,
                        bodyOverflow: getComputedStyle(document.body).overflow,
                        scrollClientHeight: dialogElement.querySelector('.auth-agreement-scroll').clientHeight,
                        transitionDuration: getComputedStyle(panel).transitionDuration,
                    };
                });

                expect(layout.dialogRole).toBe('dialog');
                expect(layout.ariaModal).toBe('true');
                expect(layout.panelTop).toBeGreaterThanOrEqual(0);
                expect(layout.panelBottom, `${preset.id} ${width}px modal layout: ${JSON.stringify(layout)}`).toBeLessThanOrEqual(layout.viewportHeight + 1);
                expect(layout.panelLeft).toBeGreaterThanOrEqual(0);
                expect(layout.panelRight).toBeLessThanOrEqual(layout.viewportWidth);
                expect(layout.agreeHeight).toBeGreaterThanOrEqual(44);
                expect(layout.closeHeight).toBeGreaterThanOrEqual(44);
                expect(layout.scrollClientHeight).toBeGreaterThan(0);
                expect(layout.documentWidth).toBeLessThanOrEqual(width);
                expect(layout.bodyOverflow).toBe('hidden');

                if (width >= 768) {
                    expect(layout.panelTop).toBeGreaterThan(0);
                    expect(layout.panelLeft).toBeGreaterThan(0);
                    expect(Number.parseFloat(layout.transitionDuration)).toBeLessThanOrEqual(0.0001);
                } else {
                    expect(layout.panelLeft).toBe(0);
                    expect(layout.panelRight).toBe(width);
                    expect(layout.panelBottom).toBe(layout.dialogRectBottom);
                }

                if (width === 360) {
                    await dialog.getByRole('button', { name: 'Close agreement' }).click();
                } else if (width === 390) {
                    await page.keyboard.press('Escape');
                } else if (width === 430) {
                    await dialog.click({ position: { x: 8, y: 8 } });
                } else {
                    await dialog.getByRole('button', { name: 'Close agreement' }).click();
                }

                await expect(dialog).toBeHidden();
                await expect(checkbox).not.toBeChecked();
                expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
                if (width === 768) await page.emulateMedia({ reducedMotion: 'no-preference' });
            }
        } finally {
            await context.close();
            await browser.close();
        }
    }
});
