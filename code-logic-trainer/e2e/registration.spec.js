import { expect, test } from '@playwright/test';

test('active step controls card height and transitions smoothly at supported widths', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 900 });
    await page.goto('/register');

    const progress = page.getByRole('progressbar', { name: 'Registration progress' });
    const next = page.getByRole('button', { name: 'Next' });

    async function checkCardBottomGap(buttonSelector, label) {
        const layout = await page.evaluate(selector => {
            const card = document.querySelector('.auth-register-form-card');
            const button = document.querySelector(selector);
            const cardRect = card.getBoundingClientRect();
            const buttonRect = button.getBoundingClientRect();

            return {
                distance: cardRect.bottom - buttonRect.bottom,
                paddingBottom: Number.parseFloat(getComputedStyle(card).paddingBottom),
            };
        }, buttonSelector);

        expect(
            Math.abs(layout.distance - layout.paddingBottom),
            `${label}: button-to-card gap ${layout.distance}px should match ${layout.paddingBottom}px padding`,
        ).toBeLessThanOrEqual(2);
    }

    await next.click();
    await expect(page.locator('#personal_email-error')).toContainText('required');
    await page.waitForTimeout(300);
    await checkCardBottomGap('.auth-register-panel--part-one .auth-register-submit', 'Step 1 with validation errors');
    await expect(progress).toHaveAttribute('aria-valuenow', '1');

    await page.locator('#personal_email').fill('registration-layout@example.test');
    await page.locator('#password').fill('StrongPassword123!');
    await page.locator('#password_confirmation').fill('StrongPassword123!');

    for (const width of [320, 360, 390, 430, 768, 1280]) {
        await page.setViewportSize({ width, height: 900 });
        await page.waitForTimeout(350);
        const initial = await page.evaluate(() => {
            const stepOne = document.querySelector('.auth-register-panel--part-one');
            const stepTwo = document.querySelector('.auth-register-panel--part-two');
            const stepOneButton = stepOne.querySelector('.auth-register-submit');
            const card = document.querySelector('.auth-register-form-card');

            return {
                stepOneHeight: stepOne.getBoundingClientRect().height,
                stepTwoHeight: stepTwo.getBoundingClientRect().height,
                stepOneButtonHeight: stepOneButton.getBoundingClientRect().height,
                documentWidth: document.documentElement.scrollWidth,
                transitionProperty: getComputedStyle(document.querySelector('.auth-register-viewport')).transitionProperty,
                transitionDuration: getComputedStyle(document.querySelector('.auth-register-viewport')).transitionDuration,
                paddingBottom: Number.parseFloat(getComputedStyle(card).paddingBottom),
            };
        });

        expect(initial.documentWidth, `Step 1 overflow at ${width}px`).toBeLessThanOrEqual(width);
        expect(initial.stepOneButtonHeight, `Next touch target at ${width}px`).toBeGreaterThanOrEqual(44);
        expect(initial.transitionProperty).toContain('height');
        expect(initial.transitionDuration).toContain('0.25s');
        await checkCardBottomGap('.auth-register-panel--part-one .auth-register-submit', `Step 1 at ${width}px`);

        const fromHeight = initial.stepOneHeight;
        const toHeight = initial.stepTwoHeight;
        await next.click();

        const forwardSamples = [];
        for (let sample = 0; sample < 12; sample += 1) {
            await page.waitForTimeout(30);
            const measurement = await page.evaluate(() => ({
                height: document.querySelector('.auth-register-viewport').getBoundingClientRect().height,
                documentWidth: document.documentElement.scrollWidth,
            }));
            forwardSamples.push(measurement.height);
            expect(measurement.documentWidth, `Forward transition overflow at ${width}px`).toBeLessThanOrEqual(width);
        }

        expect(
            forwardSamples.some(height => height > fromHeight + 2 && height < toHeight - 2),
            `Wrapper height should transition between steps at ${width}px`,
        ).toBe(true);
        await expect(progress).toHaveAttribute('aria-valuenow', '2');
        await expect(page.locator('.auth-register-panel--part-two')).toHaveAttribute('aria-hidden', 'false');
        await checkCardBottomGap('.auth-register-panel--part-two .auth-register-submit', `Step 2 at ${width}px`);

        const back = page.getByRole('button', { name: 'Back to step 1' });
        await expect(back).toBeEnabled();
        const actions = await page.locator('.auth-register-actions').evaluate(row => {
            const backButton = row.querySelector('.auth-register-back');
            const submitButton = row.querySelector('.auth-register-submit');
            const backRect = backButton.getBoundingClientRect();
            const submitRect = submitButton.getBoundingClientRect();

            return {
                rowDisplay: getComputedStyle(row).display,
                rowGap: Number.parseFloat(getComputedStyle(row).columnGap),
                backWidth: backRect.width,
                backHeight: backRect.height,
                submitHeight: submitRect.height,
                gapBetweenButtons: submitRect.left - backRect.right,
                submitRightWithinRow: submitRect.right <= row.getBoundingClientRect().right + 1,
                submitWhiteSpace: getComputedStyle(submitButton).whiteSpace,
            };
        });
        expect(actions.rowDisplay).toBe('flex');
        expect(actions.rowGap).toBe(12);
        expect(actions.backWidth).toBe(48);
        expect(actions.backHeight).toBeGreaterThanOrEqual(44);
        expect(actions.submitHeight).toBeGreaterThanOrEqual(44);
        expect(actions.submitHeight).toBe(actions.backHeight);
        expect(Math.abs(actions.gapBetweenButtons - 12)).toBeLessThanOrEqual(1);
        expect(actions.submitRightWithinRow).toBe(true);
        expect(actions.submitWhiteSpace).toBe('nowrap');
        await back.click();
        const reverseSamples = [];

        for (let sample = 0; sample < 12; sample += 1) {
            await page.waitForTimeout(30);
            const measurement = await page.evaluate(() => ({
                height: document.querySelector('.auth-register-viewport').getBoundingClientRect().height,
                documentWidth: document.documentElement.scrollWidth,
            }));
            reverseSamples.push(measurement.height);
            expect(measurement.documentWidth, `Reverse transition overflow at ${width}px`).toBeLessThanOrEqual(width);
        }

        expect(
            reverseSamples.some(height => height < toHeight - 2 && height > fromHeight + 2),
            `Wrapper height should transition back between steps at ${width}px`,
        ).toBe(true);
        await expect(progress).toHaveAttribute('aria-valuenow', '1');
        await expect(page.locator('#personal_email')).toHaveValue('registration-layout@example.test');
        await expect(page.locator('#password')).toHaveValue('StrongPassword123!');
        await checkCardBottomGap('.auth-register-panel--part-one .auth-register-submit', `Step 1 after Back at ${width}px`);
    }
});

test('agreement sentence stays in one label and server errors return to step two', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 900 });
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
    await expect(link).toHaveAttribute('href', /terms\?return=register/);
    await link.click();
    const agreementDialog = page.getByRole('dialog', { name: 'User Agreement & Academic Integrity Policy' });
    await expect(agreementDialog).toBeVisible();
    await expect(page.locator('#terms')).not.toBeChecked();
    await agreementDialog.getByRole('button', { name: 'Close agreement' }).click();
    await expect(agreementDialog).toBeHidden();
    await expect(link).toBeFocused();

    await page.locator('#name').fill('Registration Layout Test');
    await page.locator('#student_id').fill('LAYOUT-001');
    await page.locator('#year_level').click();
    await page.getByRole('option', { name: '1st Year' }).click();
    await page.getByRole('button', { name: 'Create Account' }).click();

    await expect(page).toHaveURL(/\/register$/);
    await expect(page.getByRole('progressbar', { name: 'Registration progress' })).toHaveAttribute('aria-valuenow', '2');
    await expect(page.locator('#terms-error')).toContainText('You must agree to the User Agreement');
    await expect(page.locator('#name')).toHaveValue('Registration Layout Test');
    await expect(page.locator('#year_level')).toHaveValue('1st Year');

    const serverErrorLayout = await page.evaluate(() => {
        const card = document.querySelector('.auth-register-form-card');
        const submit = document.querySelector('.auth-register-panel--part-two .auth-register-submit');

        return {
            distance: card.getBoundingClientRect().bottom - submit.getBoundingClientRect().bottom,
            paddingBottom: Number.parseFloat(getComputedStyle(card).paddingBottom),
            documentWidth: document.documentElement.scrollWidth,
        };
    });

    expect(Math.abs(serverErrorLayout.distance - serverErrorLayout.paddingBottom)).toBeLessThanOrEqual(2);
    expect(serverErrorLayout.documentWidth).toBeLessThanOrEqual(390);
});

test('registration steps and agreement fallback work without JavaScript', async ({ browser }) => {
    const context = await browser.newContext({
        javaScriptEnabled: false,
        viewport: { width: 390, height: 900 },
    });
    const page = await context.newPage();

    await page.goto('/register');
    await expect(page.locator('#personal_email')).toBeVisible();
    await expect(page.locator('#name')).toBeVisible();
    const nativeYearLevel = page.locator('#year_level-native');
    await expect(nativeYearLevel).toBeVisible();
    await nativeYearLevel.selectOption({ label: '3rd Year' });
    await expect(nativeYearLevel).toHaveValue('3rd Year');
    const submittedYearLevel = await page.evaluate(() => new FormData(document.querySelector('form')).get('year_level'));
    expect(submittedYearLevel).toBe('3rd Year');

    const layout = await page.evaluate(() => {
        const viewport = document.querySelector('.auth-register-viewport');
        const stepOne = document.querySelector('.auth-register-panel--part-one');
        const stepTwo = document.querySelector('.auth-register-panel--part-two');

        return {
            viewportDisplay: getComputedStyle(viewport).display,
            viewportOverflow: getComputedStyle(viewport).overflow,
            stepOneBottom: stepOne.getBoundingClientRect().bottom,
            stepTwoTop: stepTwo.getBoundingClientRect().top,
            documentWidth: document.documentElement.scrollWidth,
        };
    });

    expect(layout.viewportDisplay).toBe('flex');
    expect(layout.viewportOverflow).not.toBe('hidden');
    expect(layout.stepTwoTop).toBeGreaterThanOrEqual(layout.stepOneBottom);
    expect(layout.documentWidth).toBeLessThanOrEqual(390);

    await page.locator('#terms').check();
    await expect(page.locator('#terms')).toBeChecked();
    await page.locator('#terms').uncheck();
    await expect(page.locator('#terms')).not.toBeChecked();

    const policyLink = page.getByRole('link', { name: 'User Agreement & Academic Integrity Policy' });
    await expect(policyLink).toHaveAttribute('href', /terms\?return=register/);
    await policyLink.click();
    await expect(page).toHaveURL(/\/terms\?return=register$/);
    await expect(page.getByRole('link', { name: 'Back to registration' })).toHaveAttribute('href', /\/register$/);

    await context.close();
});
