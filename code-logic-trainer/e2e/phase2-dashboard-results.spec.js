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
    throw new Error('Phase 2 UI tests require the local E2E SQLite database.');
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
const screenshotDirectory = path.resolve(projectRoot, 'e2e', 'screenshots', 'phase2');
const origin = 'http://127.0.0.1:8000';

function runTinker(code, env = safeEnv) {
    return execFileSync('php', ['artisan', 'tinker', '--execute', code], {
        cwd: projectRoot,
        env,
        encoding: 'utf8',
        stdio: ['ignore', 'pipe', 'pipe'],
    });
}

function createMissedResultsSession() {
    const output = runTinker(String.raw`
$student = \App\Models\User::query()->where('email', env('E2E_STUDENT_EMAIL'))->firstOrFail();
$session = \App\Models\QuizSession::query()->create([
    'student_id' => $student->id,
    'language' => 'PHP',
    'topic' => 'E2E Loop Review',
    'score' => 1,
    'status' => 'completed',
    'type' => 'self_study',
    'answers' => [],
]);
$missed = $session->questions()->create([
    'question_text' => 'What value remains after the loop finishes?',
    'options' => ['A. 4', 'B. 5', 'C. 6', 'D. 7'],
    'correct_answer' => 'A. 4',
    'explanation' => 'Trace each iteration and update the value before checking the loop condition.',
]);
$correct = $session->questions()->create([
    'question_text' => 'How many times does this loop run?',
    'options' => ['A. Once', 'B. Twice', 'C. Three times', 'D. Never'],
    'correct_answer' => 'C. Three times',
    'explanation' => 'The loop visits values zero, one, and two.',
]);
$session->update([
    'answers' => [
        (string) $missed->id => 'B. 5',
        (string) $correct->id => 'C. Three times',
    ],
]);
echo 'PHASE2_RESULTS_ID:' . $session->id . PHP_EOL;
`);
    const id = output.split('PHASE2_RESULTS_ID:').at(-1)?.trim().split(/\r?\n/)[0];
    if (!id) throw new Error('Could not create the local missed-question results fixture.');

    return id;
}

function removeMissedResultsSession(id) {
    runTinker(String.raw`
\App\Models\QuizSession::query()
    ->where('id', (int) env('E2E_PHASE2_RESULTS_ID'))
    ->where('student_id', \App\Models\User::query()->where('email', env('E2E_STUDENT_EMAIL'))->value('id'))
    ->delete();
`, {
        ...safeEnv,
        E2E_PHASE2_RESULTS_ID: id,
    });
}

async function signIn(page) {
    await page.goto(`${origin}/login`);
    await page.getByLabel('Code Logic login address').fill(process.env.E2E_STUDENT_EMAIL);
    await page.getByRole('textbox', { name: 'Password' }).fill(process.env.E2E_STUDENT_PASSWORD);
    await page.getByRole('button', { name: 'Sign in' }).click();
    await page.waitForURL(/student\/dashboard/, { timeout: 15_000 });
}

test('student dashboard leads with learning and keeps custom quiz controls collapsed', async ({ browser }) => {
    test.setTimeout(120_000);
    await fs.mkdir(screenshotDirectory, { recursive: true });

    const mobileContext = await browser.newContext({ viewport: { width: 375, height: 900 } });
    const mobilePage = await mobileContext.newPage();
    await signIn(mobilePage);
    await mobilePage.goto(`${origin}/student/dashboard`);
    await expect(mobilePage.locator('.student-dashboard-next-step')).toBeVisible();
    await expect(mobilePage.getByRole('link', { name: 'Continue learning' })).toBeVisible();
    await expect(mobilePage.locator('#choose-your-own')).not.toHaveAttribute('open', '');
    await expect(mobilePage.locator('#topic-input')).toBeHidden();

    const menuButton = mobilePage.locator('nav button[aria-controls="primary-navigation"]');
    await expect(menuButton).toBeVisible();
    await expect(menuButton).toHaveAttribute('aria-expanded', 'false');
    const menuButtonSize = await menuButton.boundingBox();
    expect(menuButtonSize.width).toBeGreaterThanOrEqual(24);
    expect(menuButtonSize.height).toBeGreaterThanOrEqual(24);
    await menuButton.click();
    await expect(menuButton).toHaveAttribute('aria-expanded', 'true');
    await expect(mobilePage.locator('#primary-navigation').getByRole('link', { name: 'Quiz history' })).toBeVisible();
    await mobilePage.keyboard.press('Escape');
    await expect(menuButton).toHaveAttribute('aria-expanded', 'false');
    await expect(menuButton).toBeFocused();

    const undersizedTargets = await mobilePage.locator('a, button, summary, input, select, textarea, [role="button"]')
        .evaluateAll(elements => elements
            .filter(element => {
                const rect = element.getBoundingClientRect();
                const style = getComputedStyle(element);
                const hitTarget = element.closest('label') || element;
                const hitRect = hitTarget.getBoundingClientRect();
                return rect.width > 0
                    && rect.height > 0
                    && style.visibility !== 'hidden'
                    && Number(style.opacity) !== 0
                    && (element.tagName === 'INPUT' && element.closest('label')
                        ? hitRect.width < 24 || hitRect.height < 24
                        : rect.width < 24 || rect.height < 24);
            })
            .map(element => ({
                tag: element.tagName.toLowerCase(),
                text: (element.textContent || '').trim().slice(0, 40),
                width: element.getBoundingClientRect().width,
                height: element.getBoundingClientRect().height,
                labelWidth: element.closest('label')?.getBoundingClientRect().width ?? null,
                labelHeight: element.closest('label')?.getBoundingClientRect().height ?? null,
            })));
    expect(undersizedTargets).toEqual([]);
    expect(await mobilePage.evaluate(() => document.documentElement.scrollWidth))
        .toBeLessThanOrEqual(375);
    await mobilePage.screenshot({
        path: path.join(screenshotDirectory, 'dashboard-375px.png'),
        fullPage: true,
        animations: 'disabled',
    });
    await mobileContext.close();

    const desktopContext = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const desktopPage = await desktopContext.newPage();
    await signIn(desktopPage);
    await desktopPage.goto(`${origin}/student/dashboard`);
    await expect(desktopPage.getByRole('link', { name: 'Continue learning' })).toBeVisible();
    await expect(desktopPage.locator('#choose-your-own > summary')).toBeVisible();
    await desktopPage.screenshot({
        path: path.join(screenshotDirectory, 'dashboard-1280px.png'),
        fullPage: true,
        animations: 'disabled',
    });
    await desktopContext.close();
});

test('results list missed questions with their existing explanations and practice action', async ({ browser }) => {
    test.setTimeout(120_000);
    await fs.mkdir(screenshotDirectory, { recursive: true });
    const attemptId = createMissedResultsSession();

    try {
        for (const viewport of [
            { name: '1280px', width: 1280, height: 900 },
            { name: '375px', width: 375, height: 900 },
        ]) {
            const context = await browser.newContext({
                viewport: { width: viewport.width, height: viewport.height },
            });
            const page = await context.newPage();
            await signIn(page);
            await page.goto(`${origin}/student/quiz/${attemptId}/results`);
            await expect(page.getByRole('heading', { name: 'Concepts to revisit' })).toBeVisible();
            await expect(page.locator('.student-score-ring')).toHaveAttribute('aria-label', 'Quiz score: 50 percent');
            await expect(page.locator('.student-score-ring [x-text="displayedScore"]')).toHaveText('50');
            await expect(page.locator('.student-results-missed').getByText('What value remains after the loop finishes?')).toBeVisible();
            await expect(page.locator('.student-results-missed').getByText('Trace each iteration and update the value before checking the loop condition.')).toBeVisible();
            const practiceHref = await page.getByRole('link', { name: 'Practice these topics' }).getAttribute('href');
            expect(new URL(practiceHref).searchParams.get('practice_topic')).toBe('E2E Loop Review');
            if (viewport.width === 375) {
                expect(await page.evaluate(() => document.documentElement.scrollWidth))
                    .toBeLessThanOrEqual(375);
            }
            await page.screenshot({
                path: path.join(screenshotDirectory, `results-${viewport.name}.png`),
                fullPage: true,
                animations: 'disabled',
            });
            await context.close();
        }
    } finally {
        removeMissedResultsSession(attemptId);
    }
});
