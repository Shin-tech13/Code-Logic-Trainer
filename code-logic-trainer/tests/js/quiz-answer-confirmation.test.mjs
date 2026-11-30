import assert from 'node:assert/strict';
import test from 'node:test';
import { resolveQuizAnswerClick } from '../../resources/js/quiz-answer-confirmation.mjs';

test('the first answer click selects and the second click confirms', () => {
    const firstClick = resolveQuizAnswerClick(null, 'A');
    const secondClick = resolveQuizAnswerClick(firstClick.pendingAnswer, 'A');

    assert.deepEqual(firstClick, { action: 'select', pendingAnswer: 'A' });
    assert.deepEqual(secondClick, { action: 'confirm', pendingAnswer: null });
});

test('a different answer replaces the pending selection without confirming', () => {
    const firstClick = resolveQuizAnswerClick(null, 'A');
    const changedClick = resolveQuizAnswerClick(firstClick.pendingAnswer, 'B');

    assert.deepEqual(changedClick, { action: 'select', pendingAnswer: 'B' });
});
