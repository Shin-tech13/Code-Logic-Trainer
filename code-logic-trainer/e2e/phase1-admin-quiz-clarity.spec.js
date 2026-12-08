import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import crypto from 'node:crypto';
import fs from 'node:fs/promises';
import path from 'node:path';

const projectRoot = process.cwd();
const databasePath = path.resolve(projectRoot, process.env.DB_DATABASE ?? '');

if (process.env.APP_ENV !== 'local'
    || process.env.DB_CONNECTION !== 'sqlite'
    || !databasePath.startsWith(`${path.resolve(projectRoot, 'database')}${path.sep}`)
    || path.basename(databasePath) !== 'e2e.sqlite') {
    throw new Error('Phase 1 UI tests require the local E2E SQLite database.');
}

const safeEnv = {
    ...process.env,
    APP_ENV: 'local',
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: databasePath,
    APP_CONFIG_CACHE: path.join(projectRoot, 'database', 'e2e-config.php'),
    CACHE_STORE: 'array',
    SESSION_DRIVER: 'file',
    QUEUE_CONNECTION: 'sync',
};
const testSuffix = crypto.randomBytes(6).toString('hex');
const adminEmail = `phase1-admin-${testSuffix}@example.test`;
const adminPassword = `LocalAdmin-${crypto.randomBytes(18).toString('hex')}aA1!`;
const screenshotDirectory = path.resolve(projectRoot, 'e2e', 'screenshots', 'phase1');
const origin = 'http://127.0.0.1:8000';

function runTinker(code, env = safeEnv) {
    execFileSync('php', ['artisan', 'tinker', '--execute', code], {
        cwd: projectRoot,
        env,
        stdio: ['ignore', 'pipe', 'pipe'],
    });
}

function createAdminTestAccount() {
    runTinker(String.raw`
$account = \App\Models\User::query()->firstOrNew(['email' => env('E2E_PHASE1_ADMIN_EMAIL')]);
$account->name = 'Phase 1 Test Admin';
$account->password = \Illuminate\Support\Facades\Hash::make(env('E2E_PHASE1_ADMIN_PASSWORD'));
$account->email_verified_at = now();
$account->forceFill([
    'role' => \App\Models\User::ROLE_ADMIN,
    'account_status' => 'approved',
    'is_whitelisted' => false,
    'must_change_password' => false,
])->save();
`, {
        ...safeEnv,
        E2E_PHASE1_ADMIN_EMAIL: adminEmail,
        E2E_PHASE1_ADMIN_PASSWORD: adminPassword,
    });
}

function removeAdminTestAccount() {
    runTinker(String.raw`
$account = \App\Models\User::query()->where('email', env('E2E_PHASE1_ADMIN_EMAIL'))->first();
if ($account) $account->delete();
`, {
        ...safeEnv,
        E2E_PHASE1_ADMIN_EMAIL: adminEmail,
    });
}

async function signIn(page, email, password) {
    await page.goto(`${origin}/login`);
    await page.getByLabel('Code Logic login address').fill(email);
    await page.getByRole('textbox', { name: 'Password' }).fill(password);
    await page.getByRole('button', { name: 'Sign in' }).click();
    await page.waitForURL(url => !url.pathname.endsWith('/login'), { timeout: 15_000 });
}

test('admin directory uses unclipped compact account cards on mobile and the table on desktop', async ({ browser }) => {
    test.setTimeout(120_000);
    createAdminTestAccount();
    await fs.mkdir(screenshotDirectory, { recursive: true });

    try {
        const context = await browser.newContext({ viewport: { width: 375, height: 900 } });
        const page = await context.newPage();
        await signIn(page, adminEmail, adminPassword);
        await page.goto(`${origin}/users`);

        const mobileCards = page.locator('article[aria-label^="Account for"]');
        await expect(mobileCards.first()).toBeVisible();
        await expect(mobileCards.first().getByRole('heading', { level: 3 })).toBeVisible();
        await expect(mobileCards.first().locator('span.shrink-0')).toBeVisible();
        await expect(mobileCards.first().getByText('Account status')).toBeVisible();
        await expect(mobileCards.first().getByText('Actions')).toBeVisible();
        await expect(page.getByRole('link', { name: 'Add a user' })).toBeVisible();

        const mobileDimensions = await page.evaluate(() => ({
            viewport: document.documentElement.clientWidth,
            document: document.documentElement.scrollWidth,
            body: document.body.scrollWidth,
        }));
        expect(mobileDimensions.document).toBeLessThanOrEqual(mobileDimensions.viewport);
        expect(mobileDimensions.body).toBeLessThanOrEqual(mobileDimensions.viewport);
        await page.screenshot({
            path: path.join(screenshotDirectory, 'admin-users-375px.png'),
            fullPage: true,
            animations: 'disabled',
        });

        await context.close();
        const desktopContext = await browser.newContext({ viewport: { width: 1280, height: 900 } });
        const desktopPage = await desktopContext.newPage();
        await signIn(desktopPage, adminEmail, adminPassword);
        await desktopPage.goto(`${origin}/users`);
        await expect(desktopPage.getByRole('region', { name: /user accounts table/i })).toBeVisible();
        await expect(desktopPage.locator('table thead th')).toHaveCount(7);
        await expect(desktopPage.locator('article[aria-label^="Account for"]').first()).toBeHidden();
        await desktopPage.screenshot({
            path: path.join(screenshotDirectory, 'admin-users-1280px.png'),
            fullPage: true,
            animations: 'disabled',
        });
        await desktopContext.close();
    } finally {
        removeAdminTestAccount();
    }
});

test('quiz answer shows selected and locked states and announces the lock', async ({ browser }) => {
    test.setTimeout(120_000);
    const email = process.env.E2E_STUDENT_EMAIL;
    const password = process.env.E2E_STUDENT_PASSWORD;
    const context = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const page = await context.newPage();
    await fs.mkdir(screenshotDirectory, { recursive: true });
    await signIn(page, email, password);
    await page.goto(`${origin}/student/dashboard`);
    const playLink = page.locator('a[href*="/student/quiz/"][href$="/play"]').first();
    await expect(playLink).toBeVisible();
    await page.goto(new URL(await playLink.getAttribute('href'), page.url()).toString());

    const selectedOption = page.locator('.question-slide:not(.hidden) .option-btn').first();
    const liveCue = page.locator('.question-slide:not(.hidden) .answer-selection-hint');
    await expect(liveCue).toBeVisible();
    await page.screenshot({
        path: path.join(screenshotDirectory, 'quiz-play-1280px.png'),
        fullPage: true,
        animations: 'disabled',
    });

    await page.setViewportSize({ width: 375, height: 900 });
    await selectedOption.click();
    await expect(selectedOption).toHaveAttribute('aria-checked', 'true');
    await expect(selectedOption).toHaveClass(/is-selected/);
    await expect(selectedOption.locator('.student-answer-state-label')).toHaveText('Selected');
    await expect(liveCue).toHaveText('Selected. Click again to lock in.');

    await selectedOption.click();
    await expect(selectedOption).toHaveAttribute('aria-disabled', 'true');
    await expect(selectedOption).toHaveClass(/is-locked/);
    await expect(selectedOption.locator('.student-answer-state-label')).toHaveText('Answer locked');
    await expect(liveCue).toHaveText('Answer locked.');
    await expect(page.locator('.question-slide:not(.hidden) .answer-feedback')).toBeVisible();
    await page.screenshot({
        path: path.join(screenshotDirectory, 'quiz-play-375px.png'),
        fullPage: true,
        animations: 'disabled',
    });
    await context.close();
});
