import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs/promises';
import path from 'node:path';

const projectRoot = process.cwd();
const databasePath = path.resolve(projectRoot, process.env.DB_DATABASE ?? '');
const screenshotDirectory = path.resolve(projectRoot, 'e2e', 'screenshots', 'phase4');

if (process.env.APP_ENV !== 'local'
    || process.env.DB_CONNECTION !== 'sqlite'
    || !databasePath.startsWith(`${path.resolve(projectRoot, 'database')}${path.sep}`)
    || path.basename(databasePath) !== 'e2e.sqlite') {
    throw new Error('Phase 4 browser checks require the local E2E SQLite database.');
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

async function signIn(page, email, expectedPath) {
    await page.goto('/login');
    await page.getByLabel('Code Logic login address').fill(email);
    await page.getByRole('textbox', { name: 'Password' }).fill(process.env.E2E_STUDENT_PASSWORD);
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page).toHaveURL(new RegExp(expectedPath));
}

function getSeededIds() {
    const output = execFileSync('php', [
        'artisan',
        'tinker',
        '--execute',
        String.raw`$studentId=\App\Models\User::query()->where('email', env('E2E_STUDENT_EMAIL'))->value('id'); echo 'PHASE4_IDS:'.json_encode(['student'=>$studentId,'quiz'=>\App\Models\Quiz::query()->where('title','E2E Instructor Analytics Quiz')->value('id'),'active'=>\App\Models\QuizSession::query()->where('student_id',$studentId)->where('topic','E2E Arrays')->value('id'),'lobby'=>\App\Models\QuizSession::query()->where('quiz_code','E2E302')->value('id')]);`,
    ], {
        cwd: projectRoot,
        env: safeEnv,
        encoding: 'utf8',
        stdio: ['ignore', 'pipe', 'pipe'],
    });
    const json = output.split('PHASE4_IDS:').at(-1)?.trim().split(/\r?\n/)[0];
    const ids = json ? JSON.parse(json) : null;

    if (!ids || Object.values(ids).some(id => !Number.isInteger(Number(id)))) {
        throw new Error('Could not resolve the local seeded Phase 4 page IDs.');
    }

    return ids;
}

async function inspectPage(page, route, name, findings) {
    await page.goto(route);
    await expect(page.locator('body')).toBeVisible();
    await page.waitForTimeout(200);

    for (const width of [375, 1280]) {
        await page.setViewportSize({ width, height: 900 });
        await page.waitForTimeout(100);

        const diagnostics = await page.evaluate(() => {
            const visible = element => {
                const style = getComputedStyle(element);
                const rect = element.getBoundingClientRect();
                return style.display !== 'none'
                    && style.visibility !== 'hidden'
                    && Number(style.opacity) > 0
                    && rect.width > 0
                    && rect.height > 0;
            };
            const controls = [...document.querySelectorAll('input:not([type="hidden"]), select, textarea')];
            const unlabelledControls = controls
                .filter(control => visible(control)
                    && !control.labels?.length
                    && !control.getAttribute('aria-label')
                    && !control.getAttribute('aria-labelledby'))
                .map(control => `${control.tagName.toLowerCase()}#${control.id || '(no id)'}[name=${control.getAttribute('name') || 'none'}]`);
            const positiveTabIndex = [...document.querySelectorAll('[tabindex]')]
                .filter(element => Number(element.getAttribute('tabindex')) > 0)
                .map(element => `${element.tagName.toLowerCase()}#${element.id || '(no id)'}`);
            const overflowingElements = [...document.body.querySelectorAll('*')]
                .map(element => ({ element, rect: element.getBoundingClientRect() }))
                .filter(({ rect }) => rect.right > window.innerWidth + 1 || rect.left < -1)
                .slice(0, 8)
                .map(({ element, rect }) => ({
                    tag: element.tagName.toLowerCase(),
                    id: element.id || '',
                    className: typeof element.className === 'string' ? element.className.slice(0, 100) : '',
                    left: Math.round(rect.left),
                    right: Math.round(rect.right),
                    width: Math.round(rect.width),
                }));
            const textElements = [...document.querySelectorAll('h1,h2,h3,h4,p,a,button,label,th,td,li,span')]
                .filter(element => visible(element)
                    && !element.closest('[aria-hidden="true"]')
                    && [...element.childNodes].some(node => node.nodeType === Node.TEXT_NODE && node.textContent.trim()));
            const colorProblems = [];
            const parseColor = value => {
                const match = value.match(/rgba?\(([^)]+)\)/i);
                if (!match) return null;
                const channels = match[1].split(/[,\s/]+/).filter(Boolean).map(Number);
                return channels.length >= 3 ? [channels[0], channels[1], channels[2], channels[3] ?? 1] : null;
            };
            const luminance = ([r, g, b]) => {
                const linear = [r, g, b].map(channel => {
                    const normalized = channel / 255;
                    return normalized <= 0.04045 ? normalized / 12.92 : ((normalized + 0.055) / 1.055) ** 2.4;
                });
                return 0.2126 * linear[0] + 0.7152 * linear[1] + 0.0722 * linear[2];
            };
            const ratio = (foreground, background) => {
                const [high, low] = [luminance(foreground), luminance(background)].sort((a, b) => b - a);
                return (high + 0.05) / (low + 0.05);
            };
            const backgroundFor = element => {
                for (let current = element; current; current = current.parentElement) {
                    const style = getComputedStyle(current);
                    const color = parseColor(style.backgroundColor);
                    if (color && color[3] > 0.8) return [color.slice(0, 3)];
                    const gradientColors = style.backgroundImage.match(/rgba?\([^)]+\)/g) || [];
                    if (gradientColors.length > 0) {
                        const parsed = gradientColors.map(parseColor).filter(Boolean);
                        if (parsed.length >= 4
                            && parsed[0].slice(0, 3).every((channel, index) => channel === parsed[1][index])) {
                            return [parsed[0].slice(0, 3)];
                        }
                        if (parsed.length > 0) return parsed.map(color => color.slice(0, 3));
                    }
                }
                return [[20, 6, 31]];
            };

            for (const element of textElements) {
                const style = getComputedStyle(element);
                const foreground = parseColor(style.color);
                if (!foreground || foreground[3] < 0.8) continue;
                const fontSize = parseFloat(style.fontSize);
                const largeText = fontSize >= 24 || (fontSize >= 18.66 && Number(style.fontWeight) >= 700);
                const minimum = largeText ? 3 : 4.5;
                const backgrounds = backgroundFor(element);
                const minimumRatio = Math.min(...backgrounds.map(background => ratio(foreground, background)));
                if (minimumRatio < minimum) {
                    colorProblems.push({
                        text: (element.innerText || element.textContent || '').trim().replace(/\s+/g, ' ').slice(0, 80),
                        ratio: Number(minimumRatio.toFixed(2)),
                        minimum,
                        foreground: style.color,
                        backgrounds: backgrounds.map(background => `rgb(${background.join(', ')})`),
                        selector: `${element.tagName.toLowerCase()}.${typeof element.className === 'string' ? element.className.trim().split(/\s+/).slice(0, 3).join('.') : ''}`,
                    });
                }
            }

            return {
                scrollWidth: document.documentElement.scrollWidth,
                unlabelledControls,
                positiveTabIndex,
                overflowingElements,
                colorProblems: colorProblems.slice(0, 12),
            };
        });

        expect(diagnostics.scrollWidth, `${name} overflows at ${width}px: ${JSON.stringify(diagnostics.overflowingElements)}`).toBeLessThanOrEqual(width);
        expect(diagnostics.unlabelledControls, `${name} has controls without labels at ${width}px`).toEqual([]);
        expect(diagnostics.positiveTabIndex, `${name} has positive tabindex values`).toEqual([]);

        await page.screenshot({
            path: path.join(screenshotDirectory, `${name}-${width}px.png`),
            fullPage: true,
            animations: 'disabled',
        });

        await page.evaluate(() => {
            if (document.activeElement instanceof HTMLElement) document.activeElement.blur();
            window.scrollTo(0, 0);
        });
        const actualFocusOrder = [];
        const missingFocusIndicators = [];
        const focusStateNotExposed = [];
        for (let index = 0; index < 12; index += 1) {
            await page.keyboard.press('Tab');
            const focus = await page.evaluate(() => {
                const element = document.activeElement;
                if (!(element instanceof HTMLElement) || element === document.body) return null;
                const style = getComputedStyle(element);
                const label = element.getAttribute('aria-label')
                    || element.innerText?.trim()
                    || element.getAttribute('name')
                    || element.id
                    || element.tagName.toLowerCase();
                const outline = style.outlineStyle !== 'none'
                    && parseFloat(style.outlineWidth) > 0
                    && style.outlineColor !== 'rgba(0, 0, 0, 0)';
                return {
                    label: `${element.tagName.toLowerCase()}: ${label.replace(/\s+/g, ' ').slice(0, 72)}`,
                    hasIndicator: outline || style.boxShadow !== 'none',
                    outline: style.outline,
                    boxShadow: style.boxShadow,
                    focused: element.matches(':focus'),
                    focusedByKeyboard: element.matches(':focus-visible'),
                    disabled: element.matches(':disabled'),
                    classes: typeof element.className === 'string' ? element.className.slice(0, 120) : '',
                };
            });
            if (!focus) break;
            actualFocusOrder.push(focus.label);
            if (!focus.focused) focusStateNotExposed.push(focus.label);
            else if (!focus.hasIndicator) missingFocusIndicators.push(focus);
        }

        findings.push({
            page: name,
            width,
            ...diagnostics,
            actualFocusOrder,
            missingFocusIndicators,
            focusStateNotExposed,
        });
        expect(missingFocusIndicators, `${name} has focused controls without a visible indicator at ${width}px`).toEqual([]);
    }
}

test('student, professor, admin, and governance pages remain accessible at mobile and desktop widths', async ({ browser }) => {
    test.setTimeout(180_000);
    await fs.mkdir(screenshotDirectory, { recursive: true });
    const ids = getSeededIds();
    const findings = [];

    let context = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    let page = await context.newPage();
    await signIn(page, process.env.E2E_STUDENT_EMAIL, 'student/dashboard');
    for (const [route, name] of [
        ['/student/dashboard', 'student-dashboard'],
        ['/student/history', 'student-history'],
        ['/student/progress', 'student-progress'],
        ['/student/challenges', 'student-challenges'],
        ['/live/join', 'student-join'],
        [`/student/quiz/${ids.active}/play`, 'student-quiz'],
        ['/profile', 'student-profile'],
    ]) {
        await inspectPage(page, route, name, findings);
    }
    await context.close();

    context = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    page = await context.newPage();
    await signIn(page, 'e2e-instructor@code-logic-trainer.test', 'professor/dashboard');
    for (const [route, name] of [
        ['/professor/dashboard', 'professor-dashboard'],
        ['/professor/students', 'professor-students'],
        [`/professor/students/${ids.student}/summary`, 'professor-student-summary'],
        ['/professor/whitelist', 'professor-whitelist'],
        ['/professor/question-reports', 'professor-question-reports'],
        [`/professor/quizzes/${ids.quiz}/analytics`, 'professor-analytics'],
        [`/professor/sessions/${ids.lobby}/lobby`, 'professor-lobby'],
    ]) {
        await inspectPage(page, route, name, findings);
    }
    await context.close();

    context = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    page = await context.newPage();
    await signIn(page, 'e2e-admin@code-logic-trainer.test', 'users');
    await inspectPage(page, '/users', 'admin-user-directory', findings);
    await inspectPage(page, '/admin/users/create', 'admin-create-user', findings);
    await context.close();

    context = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    page = await context.newPage();
    await signIn(page, 'e2e-super-admin@code-logic-trainer.test', 'super-admin');
    await inspectPage(page, '/super-admin', 'governance-overview', findings);
    await inspectPage(page, '/super-admin/settings', 'governance-settings', findings);
    await inspectPage(page, '/super-admin/audit-logs', 'governance-audit-logs', findings);

    await fs.writeFile(
        path.join(screenshotDirectory, 'accessibility-report.json'),
        JSON.stringify(findings, null, 2),
        'utf8',
    );
    await context.close();
});
