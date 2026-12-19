import { expect, test } from '@playwright/test';

test('registration panels fit their own content and remain usable at phone widths', async ({ page }) => {
    await page.goto('/register');

    const progress = page.getByRole('progressbar', { name: 'Registration progress' });

    for (const width of [360, 390, 430]) {
        await page.setViewportSize({ width, height: 900 });
        const layout = await page.evaluate(() => {
            const stepOne = document.querySelector('.auth-register-panel--part-one');
            const stepTwo = document.querySelector('.auth-register-panel--part-two');
            const lastField = stepOne.querySelector('.auth-register-field:last-child').getBoundingClientRect();
            const nextButton = stepOne.querySelector('.auth-register-submit').getBoundingClientRect();

            return {
                stepOneHeight: stepOne.getBoundingClientRect().height,
                stepTwoHeight: stepTwo.getBoundingClientRect().height,
                lastFieldToNextGap: nextButton.top - lastField.bottom,
                touchTargets: [
                    stepOne.querySelector('.auth-register-submit'),
                    stepTwo.querySelector('.auth-register-back'),
                    stepTwo.querySelector('.auth-register-submit'),
                    document.querySelector('label[for="terms"]'),
                ].map(element => element.getBoundingClientRect().height),
                documentWidth: document.documentElement.scrollWidth,
                bodyWidth: document.body.scrollWidth,
            };
        });

        expect(layout.stepOneHeight, `Step 1 height at ${width}px`).toBeLessThan(layout.stepTwoHeight);
        expect(layout.lastFieldToNextGap, `Step 1 button gap at ${width}px`).toBeLessThan(40);
        expect(layout.touchTargets.every(height => height >= 44), `44px targets at ${width}px`).toBe(true);
        expect(layout.documentWidth, `Document overflow at ${width}px`).toBeLessThanOrEqual(width);
        expect(layout.bodyWidth, `Body overflow at ${width}px`).toBeLessThanOrEqual(width);
        await expect(progress).toHaveAttribute('aria-valuenow', '1');
    }

    await page.getByRole('button', { name: 'Next' }).click();
    await expect(page.locator('#personal_email-error')).toContainText('required');
    await expect(progress).toHaveAttribute('aria-valuenow', '1');

    await page.locator('#personal_email').fill('registration-layout@example.test');
    await page.locator('#password').fill('StrongPassword123!');
    await page.locator('#password_confirmation').fill('StrongPassword123!');

    for (const width of [360, 390, 430]) {
        await page.setViewportSize({ width, height: 900 });
        await page.getByRole('button', { name: 'Next' }).click();
        await expect(progress).toHaveAttribute('aria-valuenow', '2');
        await expect(page.locator('.auth-register-panel--part-two')).toHaveAttribute('aria-hidden', 'false');

        for (let sample = 0; sample < 9; sample += 1) {
            await page.waitForTimeout(100);
            const documentWidth = await page.evaluate(() => document.documentElement.scrollWidth);
            expect(documentWidth, `Forward transition overflow at ${width}px`).toBeLessThanOrEqual(width);
        }

        const back = page.getByRole('button', { name: 'Back' });
        await expect(back).toBeEnabled();
        await back.click();
        await expect(progress).toHaveAttribute('aria-valuenow', '1');
        await expect(page.locator('#personal_email')).toHaveValue('registration-layout@example.test');
        await expect(page.locator('#password')).toHaveValue('StrongPassword123!');
        await expect(page.locator('.auth-register-viewport')).toHaveClass(/auth-register-viewport--backward/);

        for (let sample = 0; sample < 7; sample += 1) {
            await page.waitForTimeout(100);
            const documentWidth = await page.evaluate(() => document.documentElement.scrollWidth);
            expect(documentWidth, `Reverse transition overflow at ${width}px`).toBeLessThanOrEqual(width);
        }
    }
});

test('agreement sentence stays in one label and server errors return to step two', async ({ page }) => {
    await page.goto('/register');
    await page.locator('#personal_email').fill('registration-agreement@example.test');
    await page.locator('#password').fill('StrongPassword123!');
    await page.locator('#password_confirmation').fill('StrongPassword123!');
    await page.getByRole('button', { name: 'Next' }).click();
    await expect(page.locator('.auth-register-panel--part-two')).toHaveAttribute('aria-hidden', 'false');

    const agreement = page.locator('label[for="terms"]');
    const link = agreement.getByRole('link', { name: 'User Agreement & Academic Integrity Policy' });
    const agreementDetails = await page.evaluate(() => {
        const label = document.querySelector('label[for="terms"]');
        const policyLink = label.querySelector('a');

        return {
            linkInsideLabel: policyLink.closest('label') === label,
            linkDisplay: getComputedStyle(policyLink).display,
            labelHeight: label.getBoundingClientRect().height,
        };
    });

    expect(agreementDetails.linkInsideLabel).toBe(true);
    expect(agreementDetails.linkDisplay).toBe('inline');
    expect(agreementDetails.labelHeight).toBeGreaterThanOrEqual(44);
    await expect(link).toHaveAttribute('href', /terms/);
    await page.evaluate(() => {
        document.querySelector('.auth-register-agreement-link').addEventListener('click', event => event.preventDefault(), { once: true });
    });
    await link.click();
    await expect(page.locator('#terms')).not.toBeChecked();

    await page.locator('#name').fill('Registration Layout Test');
    await page.locator('#student_id').fill('LAYOUT-001');
    await page.locator('#year_level').click();
    await page.getByRole('option', { name: '1st Year' }).click();
    await page.getByRole('button', { name: 'Create Account' }).click();

    await expect(page).toHaveURL(/\/register$/);
    await expect(page.getByRole('progressbar', { name: 'Registration progress' })).toHaveAttribute('aria-valuenow', '2');
    await expect(page.locator('#terms-error')).toContainText('You must agree to the User Agreement');
    await expect(page.locator('#name')).toHaveValue('Registration Layout Test');
});
