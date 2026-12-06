import { test, expect } from '@playwright/test';
import fs from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const studentEmail = process.env.E2E_STUDENT_EMAIL;
const studentPassword = process.env.E2E_STUDENT_PASSWORD;
const screenshotDirectory = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', 'e2e-screenshots');

async function signIn(page) {
    await page.goto('/login');
    await page.getByLabel('Code Logic login address').fill(studentEmail);
    await page.getByRole('textbox', { name: 'Password' }).fill(studentPassword);
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page).toHaveURL(/student\/dashboard/);
}

async function seededPageUrls(page) {
    await page.goto('/student/dashboard');
    const playLink = page.locator('a[href*="/student/quiz/"][href$="/play"]').first();
    await expect(playLink).toBeVisible();
    const playPath = new URL(await playLink.getAttribute('href'), page.url()).pathname;

    await page.goto('/student/history');
    const completedAttempt = page.locator('article[id^="history-attempt-self_study-"]').first();
    await expect(completedAttempt).toBeVisible();
    const attemptId = (await completedAttempt.getAttribute('id')).match(/-(\d+)$/)?.[1];
    expect(attemptId).toBeTruthy();

    return {
        play: playPath,
        results: `/student/quiz/${attemptId}/results`,
    };
}

test('student can sign in with the local seeded account', async ({ page }) => {
    await signIn(page);
    await expect(page.getByRole('heading', { name: "Today's practice" })).toBeVisible();
});

test('answer selection highlights on first click and locks on second without selecting text', async ({ page }) => {
    await signIn(page);
    const urls = await seededPageUrls(page);
    await page.goto(urls.play);

    const option = page.locator('.question-slide:not(.hidden) .option-btn').first();
    await option.click();
    await expect(option).toHaveAttribute('aria-checked', 'true');
    await expect(option).not.toHaveAttribute('aria-disabled', 'true');
    expect(await page.evaluate(() => window.getSelection()?.toString() ?? '')).toBe('');

    await option.click();
    await expect(option).toHaveAttribute('aria-disabled', 'true');
    expect(await page.evaluate(() => window.getSelection()?.toString() ?? '')).toBe('');
});

test('dashboard difficulty and question-format controls remain selectable', async ({ page }) => {
    await signIn(page);

    await page.locator('label[for="topic-difficulty-expert"]').click();
    await expect(page.locator('#topic-difficulty-expert')).toBeChecked();

    await page.locator('label[for="topic-format-fill-blank"]').click();
    await expect(page.locator('#topic-format-fill-blank')).toBeChecked();

    await page.locator('label[for="topic-format-multiple-choice"]').click();
    await expect(page.locator('#topic-format-multiple-choice')).toBeChecked();
});

test('main student navigation opens history, progress, challenges, and live join', async ({ page }) => {
    await signIn(page);

    const pages = [
        ['/student/history', /history/i],
        ['/student/progress', /progress/i],
        ['/student/challenges', /challenge/i],
        ['/live/join', /join|session/i],
    ];

    for (const [url, heading] of pages) {
        const link = page.locator(`nav a[href$="${url}"]`).first();
        await expect(link).toBeVisible();
        await link.click();
        await expect(page).toHaveURL(new RegExp(url.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '$'));
        await expect(page.getByRole('heading', { name: heading }).first()).toBeVisible();
    }
});

test('student pages render at mobile, tablet, and desktop widths', async ({ browser }) => {
    const context = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const page = await context.newPage();
    const errors = [];
    page.on('console', message => {
        if (message.type() === 'error') errors.push({ type: 'console', message: message.text() });
    });
    page.on('pageerror', error => errors.push({ type: 'pageerror', message: error.message }));

    await signIn(page);
    const urls = await seededPageUrls(page);
    const pages = [
        ['dashboard', '/student/dashboard'],
        ['quiz-play', urls.play],
        ['results', urls.results],
        ['history', '/student/history'],
        ['progress', '/student/progress'],
        ['challenges', '/student/challenges'],
        ['live-join', '/live/join'],
    ];
    const measurements = [];

    await fs.mkdir(screenshotDirectory, { recursive: true });

    for (const width of [375, 768, 1280]) {
        await page.setViewportSize({ width, height: 900 });

        for (const [name, url] of pages) {
            await page.goto(url);
            await page.locator('body').waitFor();
            await page.evaluate(() => document.fonts.ready);
            if (name === 'results') {
                const scoreRing = page.locator('.student-score-ring');
                const targetScore = (await scoreRing.getAttribute('aria-label')).match(/(\d+) percent/)[1];
                await expect(scoreRing.locator('[x-text="displayedScore"]')).toHaveText(targetScore);
            }
            await page.screenshot({
                path: path.join(screenshotDirectory, `${name}-${width}x900.png`),
                fullPage: true,
                animations: 'disabled',
            });

            const layout = await page.evaluate(() => ({
                viewportWidth: window.innerWidth,
                documentWidth: document.documentElement.scrollWidth,
                bodyWidth: document.body.scrollWidth,
                horizontalScrollContainers: [...document.querySelectorAll('body *')]
                    .filter(element => {
                        const style = getComputedStyle(element);
                        return /(auto|scroll)/.test(`${style.overflowX} ${style.overflow}`)
                            && element.scrollWidth > element.clientWidth + 1;
                    })
                    .map(element => ({
                        tag: element.tagName.toLowerCase(),
                        className: typeof element.className === 'string' ? element.className : '',
                        label: element.getAttribute('aria-label'),
                    })),
            }));

            measurements.push({
                page: name,
                width,
                url: page.url(),
                ...layout,
                pageOverflow: layout.documentWidth > width + 1 || layout.bodyWidth > width + 1,
            });
        }
    }

    await fs.writeFile(
        path.join(screenshotDirectory, 'audit.json'),
        JSON.stringify({ measurements, consoleErrors: errors }, null, 2),
    );

    expect(errors, 'Unexpected browser console or page errors').toEqual([]);
    expect(
        measurements.filter(result => result.pageOverflow),
        'Unexpected horizontal page overflow',
    ).toEqual([]);

    await context.close();
});
