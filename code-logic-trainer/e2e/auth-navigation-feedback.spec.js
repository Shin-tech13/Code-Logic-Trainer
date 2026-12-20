import { chromium, devices, expect, test, webkit } from '@playwright/test';

const presets = [
    { browserType: webkit, device: 'iPhone 16 Pro', id: 'webkit-iphone16' },
    { browserType: chromium, device: 'Pixel 7', id: 'chromium-pixel7' },
];
const baseUrl = 'http://127.0.0.1:8000';
const fast3gLatencyMs = 562;
const fast3gDownloadBytesPerSecond = 1.6 * 1024 * 1024 / 8;
const fast3gUploadBytesPerSecond = 750 * 1024 / 8;

const delay = milliseconds => new Promise(resolve => setTimeout(resolve, milliseconds));

async function configureSlowNetwork(context, page, preset, requests) {
    let heldRegisterNavigation = false;

    if (preset.browserType === chromium) {
        const session = await context.newCDPSession(page);
        await session.send('Network.enable');
        await session.send('Network.emulateNetworkConditions', {
            offline: false,
            latency: fast3gLatencyMs,
            downloadThroughput: fast3gDownloadBytesPerSecond,
            uploadThroughput: fast3gUploadBytesPerSecond,
            connectionType: 'cellular3g',
        });

        await context.route('**/*', async route => {
            const request = route.request();
            const url = new URL(request.url());
            const holdRegister = !heldRegisterNavigation
                && request.method() === 'GET'
                && request.isNavigationRequest()
                && url.pathname === '/register';
            const holdSubmit = request.method() === 'POST'
                && ['/login', '/register'].includes(url.pathname);

            if (!holdRegister && !holdSubmit) {
                await route.continue();
                return;
            }

            if (holdRegister) {
                heldRegisterNavigation = true;
                requests.registerNavigation += 1;
            } else if (url.pathname === '/login') {
                requests.loginPost += 1;
            } else {
                requests.registerPost += 1;
            }

            const response = await route.fetch();
            await delay(holdRegister || holdSubmit ? 3000 : 0);
            await route.fulfill({ response });
            if (holdSubmit && url.pathname === '/register') requests.registerPostCompleted += 1;
        });

        return;
    }

    await context.route('**/*', async route => {
        const request = route.request();
        const url = new URL(request.url());
        const holdRegister = !heldRegisterNavigation
            && request.method() === 'GET'
            && request.isNavigationRequest()
            && url.pathname === '/register';
        const holdSubmit = request.method() === 'POST'
            && ['/login', '/register'].includes(url.pathname);

        if (holdRegister) {
            heldRegisterNavigation = true;
            requests.registerNavigation += 1;
        } else if (holdSubmit && url.pathname === '/login') {
            requests.loginPost += 1;
        } else if (holdSubmit) {
            requests.registerPost += 1;
        }

        const response = await route.fetch();
        const body = await response.body();
        const transferDelay = fast3gLatencyMs + (body.byteLength / fast3gDownloadBytesPerSecond) * 1000;
        await delay(transferDelay + (holdRegister || holdSubmit ? 3000 : 0));
        await route.fulfill({ response, body });
        if (holdSubmit && url.pathname === '/register') requests.registerPostCompleted += 1;
    });
}

async function readFeedback(page) {
    return page.evaluate(() => {
        const progress = document.querySelector('[data-auth-navigation-progress]');
        const card = document.querySelector('.auth-login-form-card, .auth-register-form-card, .auth-guest-navigation-card');
        const link = document.querySelector('.auth-navigation-link-pending');

        return {
            pending: document.documentElement.classList.contains('auth-navigation-pending'),
            progressOpacity: Number.parseFloat(getComputedStyle(progress).opacity),
            progressDisplay: getComputedStyle(progress).display,
            progressHeight: progress.getBoundingClientRect().height,
            cardOpacity: Number.parseFloat(getComputedStyle(card).opacity),
            linkTransform: link ? getComputedStyle(link).transform : null,
            documentWidth: document.documentElement.scrollWidth,
            viewportWidth: window.innerWidth,
        };
    });
}

async function clickSubmitAndReadFeedback(page, selector) {
    return page.evaluate((buttonSelector) => {
        const button = document.querySelector(buttonSelector);
        button.click();

        const progress = document.querySelector('[data-auth-navigation-progress]');
        const card = document.querySelector('.auth-login-form-card, .auth-register-form-card, .auth-guest-navigation-card');
        const spinner = button.querySelector('[x-show="loading"]');

        const feedback = {
            pending: document.documentElement.classList.contains('auth-navigation-pending'),
            progressOpacity: Number.parseFloat(getComputedStyle(progress).opacity),
            cardOpacity: Number.parseFloat(getComputedStyle(card).opacity),
            ariaBusy: button.getAttribute('aria-busy'),
            disabled: button.disabled,
            spinnerDisplay: getComputedStyle(spinner).display,
            buttonWidth: button.getBoundingClientRect().width,
            documentWidth: document.documentElement.scrollWidth,
            viewportWidth: window.innerWidth,
        };

        button.click();
        return feedback;
    }, selector);
}

test('guest auth navigation gives immediate feedback on slow networks', async () => {
    test.setTimeout(180_000);

    for (const preset of presets) {
        const browser = await preset.browserType.launch();
        const context = await browser.newContext({ ...devices[preset.device] });
        const page = await context.newPage();
        const requests = { registerNavigation: 0, loginPost: 0, registerPost: 0, registerPostCompleted: 0 };

        try {
            await configureSlowNetwork(context, page, preset, requests);
            await page.addInitScript(() => {
                document.addEventListener('alpine:initialized', () => {
                    document.documentElement.dataset.alpineReady = 'true';
                }, { once: true });
            });
            await page.goto(`${baseUrl}/login`);
            await expect(page.getByRole('button', { name: 'Sign in' })).toBeVisible();
            await page.waitForFunction(() => document.documentElement.dataset.alpineReady === 'true');

            const createAccountLink = page.getByRole('link', { name: 'Create an account' });
            await createAccountLink.evaluate(link => {
                link.addEventListener('click', event => event.preventDefault(), { once: true });
                link.click();
            });
            await page.waitForTimeout(100);

            const linkFeedback = await readFeedback(page);
            expect(linkFeedback.pending).toBe(true);
            expect(linkFeedback.progressOpacity).toBeGreaterThan(0.9);
            expect(linkFeedback.progressHeight).toBe(3);
            expect(linkFeedback.cardOpacity).toBeLessThan(1);
            expect(linkFeedback.linkTransform).not.toBe('none');
            expect(linkFeedback.documentWidth).toBeLessThanOrEqual(linkFeedback.viewportWidth);

            await page.goto(`${baseUrl}/register`);
            await page.waitForFunction(() => document.documentElement.dataset.alpineReady === 'true');
            expect(requests.registerNavigation).toBe(1);
            await expect(page.getByRole('progressbar', { name: 'Registration progress' })).toHaveAttribute('aria-valuenow', '1');
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);

            await page.goBack({ waitUntil: 'domcontentloaded' });
            await expect(page).toHaveURL(/\/login$/);
            await expect.poll(() => page.evaluate(() => (
                document.documentElement.classList.contains('auth-navigation-pending')
            ))).toBe(false);
            await page.getByLabel('Login address').fill(`slow-network-${preset.id}-${Date.now()}@example.test`);
            await page.locator('#password').fill('incorrect-password');

            const signInButton = page.getByRole('button', { name: 'Sign in' });
            const signInButtonWidth = await signInButton.evaluate(button => button.getBoundingClientRect().width);
            const signInFeedback = await clickSubmitAndReadFeedback(page, '[data-auth-submit-button]');
            expect(signInFeedback.pending).toBe(true);
            expect(signInFeedback.progressOpacity).toBeGreaterThan(0.9);
            expect(signInFeedback.cardOpacity).toBeLessThan(1);
            expect(signInFeedback.ariaBusy).toBe('true');
            expect(signInFeedback.disabled).toBe(true);
            expect(signInFeedback.spinnerDisplay).not.toBe('none');
            expect(signInFeedback.buttonWidth).toBe(signInButtonWidth);
            expect(signInFeedback.documentWidth).toBeLessThanOrEqual(signInFeedback.viewportWidth);

            const loginResponse = page.waitForResponse(response => (
                response.request().method() === 'POST'
                && new URL(response.url()).pathname === '/login'
            ));
            await loginResponse;
            expect(requests.loginPost).toBe(1);
            await expect(page.locator('#login-error-banner')).toBeVisible();
            await expect(page).toHaveURL(/\/login$/);
            await expect(page.getByRole('button', { name: 'Sign in' })).toBeEnabled();

            await page.emulateMedia({ reducedMotion: 'reduce' });
            const forgotLink = page.getByRole('link', { name: 'Forgot password?' });
            await forgotLink.evaluate(link => {
                link.addEventListener('click', event => event.preventDefault(), { once: true });
                link.click();
            });
            await page.waitForTimeout(100);
            await page.waitForFunction(() => document.documentElement.classList.contains('auth-navigation-pending'));
            const reducedMotionFeedback = await readFeedback(page);
            expect(reducedMotionFeedback.pending).toBe(true);
            expect(reducedMotionFeedback.progressDisplay).toBe('none');
            expect(reducedMotionFeedback.cardOpacity).toBe(1);
            expect(reducedMotionFeedback.linkTransform).not.toBe('none');
            await page.goto(`${baseUrl}/forgot-password`);
            await page.waitForURL('**/forgot-password');
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);

            await page.goBack({ waitUntil: 'domcontentloaded' });
            await expect(page).toHaveURL(/\/login$/);
            await expect.poll(() => page.evaluate(() => (
                document.documentElement.classList.contains('auth-navigation-pending')
            ))).toBe(false);
            await page.goForward({ waitUntil: 'domcontentloaded' });
            await expect(page).toHaveURL(/\/forgot-password$/);
            await page.goBack({ waitUntil: 'domcontentloaded' });
            await expect(page).toHaveURL(/\/login$/);
            await page.emulateMedia({ reducedMotion: 'no-preference' });

            await page.goto(`${baseUrl}/register`);
            await page.waitForFunction(() => document.documentElement.dataset.alpineReady === 'true');
            await page.locator('#personal_email').fill(`feedback-${preset.id}-${Date.now()}@example.test`);
            await page.locator('#password').fill('StrongPassword123!');
            await page.locator('#password_confirmation').fill('StrongPassword123!');
            await page.getByRole('button', { name: 'Next' }).click();
            await expect(page.getByRole('progressbar', { name: 'Registration progress' })).toHaveAttribute('aria-valuenow', '2');
            await expect(page.getByRole('button', { name: 'Back to step 1' })).toBeEnabled();
            await page.locator('#name').fill('Feedback Student');
            await page.locator('#student_id').fill(`FEEDBACK-${preset.id}-${Date.now()}`);
            await page.locator('#year_level').click();
            await page.getByRole('option', { name: '3rd Year' }).click();
            await page.locator('#terms').click();
            const agreementDialog = page.getByRole('dialog', { name: 'User Agreement & Academic Integrity Policy' });
            await agreementDialog.locator('.auth-agreement-scroll').evaluate(element => {
                element.scrollTop = element.scrollHeight;
            });
            await agreementDialog.getByRole('button', { name: 'I agree' }).click();

            const createButton = page.getByRole('button', { name: 'Create Account' });
            const createButtonWidth = await createButton.evaluate(button => button.getBoundingClientRect().width);
            const createFeedback = await clickSubmitAndReadFeedback(page, '[data-auth-submit-button]');
            expect(createFeedback.pending).toBe(true);
            expect(createFeedback.progressOpacity).toBeGreaterThan(0.9);
            expect(createFeedback.cardOpacity).toBeLessThan(1);
            expect(createFeedback.ariaBusy).toBe('true');
            expect(createFeedback.disabled).toBe(true);
            expect(createFeedback.spinnerDisplay).not.toBe('none');
            expect(createFeedback.buttonWidth).toBe(createButtonWidth);
            expect(createFeedback.documentWidth).toBeLessThanOrEqual(createFeedback.viewportWidth);

            const registerResponse = page.waitForResponse(response => (
                response.request().method() === 'POST'
                && new URL(response.url()).pathname === '/register'
            ));
            await registerResponse;
            expect(requests.registerPost).toBe(1);
            await expect.poll(() => requests.registerPostCompleted).toBe(1);
        } finally {
            await context.unrouteAll({ behavior: 'ignoreErrors' });
            await context.close();
            await browser.close();
        }
    }
});
