import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs/promises';
import path from 'node:path';

const projectRoot = process.cwd();
const databasePath = path.resolve(projectRoot, process.env.DB_DATABASE ?? '');
const screenshotDirectory = path.resolve(projectRoot, 'e2e', 'screenshots', 'phase3');
const instructorEmail = 'e2e-instructor@code-logic-trainer.test';

if (process.env.APP_ENV !== 'local'
    || process.env.DB_CONNECTION !== 'sqlite'
    || !databasePath.startsWith(`${path.resolve(projectRoot, 'database')}${path.sep}`)
    || path.basename(databasePath) !== 'e2e.sqlite') {
    throw new Error('Phase 3 browser tests require the local E2E SQLite database.');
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

async function signInInstructor(page) {
    await page.goto('/login');
    await page.getByLabel('Code Logic login address').fill(instructorEmail);
    await page.getByRole('textbox', { name: 'Password' }).fill(process.env.E2E_STUDENT_PASSWORD);
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page).toHaveURL(/professor\/dashboard/);
}

async function signInStudent(page) {
    await page.goto('/login');
    await page.getByLabel('Code Logic login address').fill(process.env.E2E_STUDENT_EMAIL);
    await page.getByRole('textbox', { name: 'Password' }).fill(process.env.E2E_STUDENT_PASSWORD);
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page).toHaveURL(/student\/dashboard/);
}

async function openSeededQuiz(page) {
    await page.goto('/professor/dashboard');
    const quizLink = page.getByRole('link', { name: 'E2E Instructor Analytics Quiz' }).first();
    await expect(quizLink).toBeVisible();
    await page.goto(await quizLink.getAttribute('href'));
}

async function takeViewportScreenshots(page, name) {
    await fs.mkdir(screenshotDirectory, { recursive: true });

    for (const width of [375, 1280]) {
        await page.setViewportSize({ width, height: 900 });
        await page.screenshot({
            path: path.join(screenshotDirectory, `${name}-${width}px.png`),
            fullPage: true,
            animations: 'disabled',
        });
        if (width === 375) {
            expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        }
    }
}

function getSeededLobbyId() {
    const output = execFileSync('php', [
        'artisan',
        'tinker',
        '--execute',
        String.raw`echo 'PHASE3_LOBBY_ID:'.\App\Models\QuizSession::query()->where('quiz_code', 'E2E302')->value('id');`,
    ], {
        cwd: projectRoot,
        env: safeEnv,
        encoding: 'utf8',
        stdio: ['ignore', 'pipe', 'pipe'],
    });
    const id = output.split('PHASE3_LOBBY_ID:').at(-1)?.trim().split(/\r?\n/)[0];
    if (!id || !/^\d+$/.test(id)) {
        throw new Error('Could not resolve the local seeded instructor lobby.');
    }

    return id;
}

test('instructor reviews extracted questions, previews them, and reaches save or launch', async ({ browser }) => {
    test.setTimeout(120_000);
    const context = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const page = await context.newPage();
    await signInInstructor(page);
    await openSeededQuiz(page);

    await expect(page.getByRole('heading', { name: 'Step 2: Review extracted questions' })).toBeVisible();
    await expect(page.getByText('Professor review recommended')).toBeVisible();
    await page.getByRole('group', { name: 'Question review mode' }).getByRole('button', { name: 'Preview as a student' }).click();
    const studentPreview = page.locator('article[x-show="previewAsStudent"]').first();
    await expect(studentPreview).toBeVisible();
    await expect(studentPreview.getByText('(Correct)', { exact: true })).toHaveCount(0);
    await expect(studentPreview.getByText('Explanation:', { exact: false })).toHaveCount(0);
    await page.getByRole('group', { name: 'Question review mode' }).getByRole('button', { name: 'Review questions' }).click();
    await expect(page.locator('#quiz-settings')).toContainText('Step 4: Save or launch');
    await expect(page.getByRole('button', { name: 'Save quiz settings' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Start live session' })).toBeVisible();
    await takeViewportScreenshots(page, 'quiz-review');
    await context.close();
});

test('instructor analytics highlights attention signals from the managed cohort', async ({ page }) => {
    await signInInstructor(page);
    await openSeededQuiz(page);
    await page.getByRole('link', { name: 'View analytics' }).click();

    await expect(page.getByRole('heading', { name: 'What needs attention?' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Hardest questions' })).toBeVisible();
    const attention = page.getByRole('region', { name: 'What needs attention?' });
    await expect(attention.getByText('Which value does the loop leave in total?')).toBeVisible();
    await expect(page.getByText('Students who may benefit from follow-up')).toBeVisible();
    await expect(page.getByText(/\d+ joined, not submitted/)).toBeVisible();
    await takeViewportScreenshots(page, 'quiz-analytics');
});

test('instructor can view the managed student summary and report review status', async ({ page }) => {
    await signInInstructor(page);
    await page.goto('/professor/students');
    const studentRow = page.getByRole('row').filter({ hasText: 'E2E Test Student' });
    await studentRow.getByRole('link', { name: 'View summary' }).click();

    await expect(page.getByRole('heading', { name: 'E2E Test Student' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Recent attempts' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Missed topics and explanations' })).toBeVisible();
    await expect(page.getByText('Add each value before checking the loop condition.')).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Question report reviews' })).toBeVisible();
    await expect(page.getByRole('region', { name: 'Question report reviews' })
        .getByText('Local test report for instructor review.').first()).toBeVisible();
    await takeViewportScreenshots(page, 'student-summary');
});

test('live lobby foregrounds the join code, participant count, and monitoring caution', async ({ browser }) => {
    const lobbyId = getSeededLobbyId();
    const context = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const page = await context.newPage();
    await signInInstructor(page);
    await page.goto(`/professor/sessions/${lobbyId}/lobby`);

    await expect(page.getByText('Join code', { exact: true })).toBeVisible();
    await expect(page.getByText('E2E302', { exact: true })).toBeVisible();
    await expect(page.getByRole('region', { name: 'Join code and session launch' }).getByText('Participants', { exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Start quiz' })).toBeVisible();
    const flaggedParticipantRow = page.getByRole('row').filter({ hasText: '2 tab switches' });
    await expect(flaggedParticipantRow.getByText('May signal loss of focus; not proof of misconduct.')).toBeVisible();
    const joinLink = page.getByRole('link', { name: 'Scan to open the live quiz join page with the code filled in' });
    await expect(joinLink.locator('img')).toHaveAttribute('src', /^data:image\/svg\+xml;base64,/);
    const joinUrl = await joinLink.getAttribute('href');
    expect(new URL(joinUrl).searchParams.get('quiz_code')).toBe('E2E302');
    await takeViewportScreenshots(page, 'live-lobby');
    const studentContext = await browser.newContext();
    const studentPage = await studentContext.newPage();
    await signInStudent(studentPage);
    await studentPage.goto(joinUrl);
    await expect(studentPage.locator('#quiz_code')).toHaveValue('E2E302');
    await studentContext.close();
    await context.close();
});
