import { chromium, devices, expect, test, webkit } from '@playwright/test';

const presets = [
    { browserType: webkit, device: 'iPhone 16 Pro', id: 'webkit-iphone16' },
    { browserType: chromium, device: 'Pixel 7', id: 'chromium-pixel7' },
];

const baseUrl = 'http://127.0.0.1:8000';

async function enterStepTwo(page, email) {
    await page.goto(`${baseUrl}/register`);
    await page.locator('#personal_email').fill(email);
    await page.locator('#password').fill('StrongPassword123!');
    await page.locator('#password_confirmation').fill('StrongPassword123!');
    await page.getByRole('button', { name: 'Next' }).click();
    await expect(page.getByRole('progressbar', { name: 'Registration progress' })).toHaveAttribute('aria-valuenow', '2');
    await expect(page.getByRole('button', { name: 'Back to step 1' })).toBeEnabled();
}

async function watchArrowAnimations(page) {
    await page.evaluate(() => {
        const arrowElement = document.querySelector('.auth-register-back svg');
        const nativeAnimate = arrowElement.animate.bind(arrowElement);
        window.backArrowAnimationCalls = 0;
        arrowElement.animate = (...args) => {
            window.backArrowAnimationCalls += 1;
            return nativeAnimate(...args);
        };
    });
}

test('registration Back arrow animates on activation without double triggers', async () => {
    test.setTimeout(120_000);

    for (const preset of presets) {
        const browser = await preset.browserType.launch();
        const context = await browser.newContext({ ...devices[preset.device] });
        const page = await context.newPage();

        try {
            const email = `back-animation-${preset.id}@example.test`;
            const password = 'StrongPassword123!';
            await enterStepTwo(page, email);

            const back = page.getByRole('button', { name: 'Back to step 1' });
            const arrow = page.locator('.auth-register-back svg');
            const restingX = await arrow.evaluate(element => {
                const transform = getComputedStyle(element).transform;
                return transform === 'none' ? 0 : new DOMMatrixReadOnly(transform).m41;
            });
            expect(restingX).toBe(0);

            await watchArrowAnimations(page);
            await page.evaluate(() => {
                const button = document.querySelector('.auth-register-back');
                const arrowElement = button.querySelector('svg');
                window.backArrowSamplesPromise = new Promise(resolve => {
                    const readSample = at => {
                        const style = getComputedStyle(arrowElement);
                        return {
                            at,
                            x: style.transform === 'none' ? 0 : new DOMMatrixReadOnly(style.transform).m41,
                            opacity: Number.parseFloat(style.opacity),
                            documentWidth: document.documentElement.scrollWidth,
                            viewportWidth: window.innerWidth,
                            step: document.querySelector('[role="progressbar"]').getAttribute('aria-valuenow'),
                        };
                    };

                    button.addEventListener('click', () => {
                        const samples = [readSample(0)];
                        for (const at of [60, 120, 200, 360]) {
                            window.setTimeout(() => window.requestAnimationFrame(() => samples.push(readSample(at))), at);
                        }
                        window.setTimeout(() => resolve(samples), 450);
                    }, { capture: true, once: true });
                });
            });
            await back.click();

            const samples = await page.evaluate(() => window.backArrowSamplesPromise);

            expect(samples[0].x).toBeGreaterThanOrEqual(0);
            expect(samples[1].x).toBeGreaterThan(0);
            expect(samples[1].x).toBeLessThan(7);
            expect(samples[2].x).toBeGreaterThanOrEqual(5);
            expect(samples[3].x).toBeLessThan(samples[2].x);
            expect(samples[4].x).toBeGreaterThanOrEqual(-13);
            expect(samples[4].x).toBeLessThanOrEqual(-11);
            expect(samples[4].opacity).toBeCloseTo(0.6, 1);
            expect(samples.every(sample => sample.documentWidth <= sample.viewportWidth)).toBe(true);
            expect(samples[3].step).toBe('1');

            await expect(page.locator('#personal_email')).toBeFocused();
            await expect(page.locator('#personal_email')).toHaveValue(email);
            await expect(page.locator('#password')).toHaveValue(password);
            await expect(page.locator('#password_confirmation')).toHaveValue(password);
            await expect.poll(() => arrow.evaluate(element => {
                const transform = getComputedStyle(element).transform;
                return transform === 'none' ? 0 : new DOMMatrixReadOnly(transform).m41;
            })).toBe(0);

            await enterStepTwo(page, email);
            await watchArrowAnimations(page);
            await back.dblclick({ delay: 50 });
            await expect(page.getByRole('progressbar', { name: 'Registration progress' })).toHaveAttribute('aria-valuenow', '1');
            await expect(page.locator('#personal_email')).toBeFocused();
            expect(await page.evaluate(() => window.backArrowAnimationCalls)).toBe(1);

            await enterStepTwo(page, email);
            await watchArrowAnimations(page);
            await back.focus();
            await page.keyboard.press(preset.id === 'webkit-iphone16' ? 'Space' : 'Enter');
            await expect(page.getByRole('progressbar', { name: 'Registration progress' })).toHaveAttribute('aria-valuenow', '1');
            await expect(page.locator('#personal_email')).toBeFocused();
            expect(await page.evaluate(() => window.backArrowAnimationCalls)).toBe(1);
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);

            await page.emulateMedia({ reducedMotion: 'reduce' });
            await enterStepTwo(page, email);
            await watchArrowAnimations(page);
            await back.click();
            await expect(page.getByRole('progressbar', { name: 'Registration progress' })).toHaveAttribute('aria-valuenow', '1');
            await expect(page.locator('#personal_email')).toBeFocused();
            expect(await page.evaluate(() => window.backArrowAnimationCalls)).toBe(0);
        } finally {
            await context.close();
            await browser.close();
        }
    }
});
