import { test, expect } from '@playwright/test';
import fs from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const studentEmail = process.env.E2E_STUDENT_EMAIL;
const studentPassword = process.env.E2E_STUDENT_PASSWORD;
const screenshotDirectory = path.resolve(path.dirname(fileURLToPath(import.meta.url)), 'screenshots', 'file-drop');

async function openPdfBuilder(page) {
    await page.goto('/login');
    await page.getByLabel('Code Logic login address').fill(studentEmail);
    await page.getByRole('textbox', { name: 'Password' }).fill(studentPassword);
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page).toHaveURL(/student\/dashboard/);

    await page.getByText('More practice and progress', { exact: false }).first().click();
    await page.locator('.student-dashboard-pdf summary').click();
    await expect(page.locator('#document-pdf')).toBeAttached();
}

test('student PDF upload pill signals drag-over and accepts a dropped PDF', async ({ page }) => {
    await openPdfBuilder(page);

    const pill = page.locator('.file-drop-pill');
    await pill.evaluate((element) => {
        const dataTransfer = new DataTransfer();
        element.dispatchEvent(new DragEvent('dragenter', { bubbles: true, cancelable: true, dataTransfer }));
        element.dispatchEvent(new DragEvent('dragover', { bubbles: true, cancelable: true, dataTransfer }));
    });
    await expect(pill).toContainText('Release to upload');

    await pill.evaluate((element) => {
        const file = new File(['%PDF-1.4\nvalid local e2e fixture'], 'course-notes.pdf', { type: 'application/pdf' });
        const dataTransfer = new DataTransfer();
        dataTransfer.items.add(file);
        element.dispatchEvent(new DragEvent('drop', { bubbles: true, cancelable: true, dataTransfer }));
    });
    await expect(pill).toContainText('course-notes.pdf');
    await expect(pill.locator('.file-drop-badge')).toHaveText('PDF');
});

test('student PDF upload pill shows the selected file at mobile and desktop widths', async ({ page }) => {
    await openPdfBuilder(page);

    await page.locator('#document-pdf').setInputFiles({
        name: 'lesson.pdf',
        mimeType: 'application/pdf',
        buffer: Buffer.from('%PDF-1.4\nvalid local e2e fixture'),
    });
    await expect(page.locator('.file-drop-pill')).toContainText('lesson.pdf');
    await expect(page.locator('.file-drop-badge')).toHaveText('PDF');

    await fs.mkdir(screenshotDirectory, { recursive: true });
    for (const width of [375, 1280]) {
        await page.setViewportSize({ width, height: 900 });
        await page.screenshot({
            path: path.join(screenshotDirectory, `student-dashboard-${width}.png`),
            fullPage: true,
            animations: 'disabled',
        });
    }
});

test('student PDF upload rejects a non-PDF file with a retry path', async ({ page }) => {
    await openPdfBuilder(page);

    await page.locator('.file-drop-pill').evaluate((element) => {
        const file = new File(['not a PDF'], 'notes.txt', { type: 'text/plain' });
        const dataTransfer = new DataTransfer();
        dataTransfer.items.add(file);
        element.dispatchEvent(new DragEvent('drop', { bubbles: true, cancelable: true, dataTransfer }));
    });

    await expect.poll(() => page.locator('.file-drop').evaluate(element => window.Alpine.$data(element).state)).toBe('error');
    await expect(page.getByRole('alert')).toContainText('Only PDF files are allowed');
    await expect(page.locator('.file-drop-pill')).toContainText('Choose another file');
    await expect(page.locator('#document-pdf')).toHaveValue('');
});
