import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { Script } from 'node:vm';
import test from 'node:test';

const view = await readFile(new URL('../resources/views/student/play.blade.php', import.meta.url), 'utf8');
const scriptMatch = view.match(/<script>([\s\S]*?)<\/script>/);

function getScript() {
    assert.ok(scriptMatch, 'quiz play view should contain its interaction script');

    return scriptMatch[1]
        .replace('@json($secondsPerQuestion)', '30')
        .replace('@json($timerEnabled)', 'false')
        .replace(String.raw`@json(\App\Http\Controllers\StudentQuizController::TIMEOUT_ANSWER)`, '"__timeout__"')
        .replace('@js($session->dart_mode)', '"none"')
        .replace('@json((int) $session->node_bonus)', '0')
        .replace('@json($session->bonus_pending)', 'false')
        .replace('@json((int) $session->score)', '0')
        .replace(/\{\{\s*route\([^}]+\)\s*\}\}/g, '/test-route')
        .replace('{{ csrf_token() }}', 'test-token');
}

function extractFunction(script, name, parameters) {
    const match = script.match(new RegExp(
        `function ${name}\\(${parameters}\\) \\{[\\s\\S]*?\\n            \\}`
    ));
    assert.ok(match, `${name} helper should exist`);

    return match[0];
}

function createClassList(initial = []) {
    const values = new Set(initial);

    return {
        add(...names) {
            names.forEach(name => values.add(name));
        },
        remove(...names) {
            names.forEach(name => values.delete(name));
        },
        toggle(name, force) {
            const shouldAdd = force === undefined ? !values.has(name) : force;
            if (shouldAdd) values.add(name);
            else values.delete(name);
            return shouldAdd;
        },
        contains(name) {
            return values.has(name);
        },
    };
}

function createOption(value) {
    const lockIcon = { classList: createClassList(['hidden']) };

    return {
        dataset: { option: value },
        attributes: {},
        classList: createClassList(),
        disabled: false,
        tabIndex: -1,
        lockIcon,
        setAttribute(name, content) {
            this.attributes[name] = content;
        },
        getAttribute(name) {
            return this.attributes[name] ?? null;
        },
        removeAttribute(name) {
            delete this.attributes[name];
        },
        querySelector(selector) {
            return selector === '.student-answer-lock-icon' ? lockIcon : null;
        },
    };
}

test('quiz play inline script parses and keeps the existing answer endpoint', () => {
    const script = getScript();

    assert.match(script, /button\.addEventListener\('click', \(\) => handleOptionClick\(slide, button\)\)/);
    assert.match(script, /checkAnswer\(slide, answer, false\)/);
    assert.match(view, /route\('student\.quiz\.answer', \$session->id\)/);
    assert.doesNotThrow(() => new Script(script));
});

test('one click selects, switching moves selection, and a second click locks without a timer', () => {
    const script = getScript();
    const selectOption = new Script(`(${extractFunction(script, 'selectAnswerOption', 'slide, selectedButton')})`)
        .runInNewContext();
    const options = [createOption('A'), createOption('B')];
    const slide = {
        dataset: {},
        querySelectorAll: () => options,
    };

    selectOption(slide, options[0]);
    assert.equal(slide.dataset.pendingAnswer, 'A');
    assert.equal(options[0].attributes['aria-checked'], 'true');
    assert.equal(options[0].tabIndex, 0);
    assert.equal(options[0].classList.contains('is-selected'), true);

    selectOption(slide, options[1]);
    assert.equal(slide.dataset.pendingAnswer, 'B');
    assert.equal(options[0].attributes['aria-checked'], 'false');
    assert.equal(options[0].tabIndex, -1);
    assert.equal(options[0].classList.contains('is-selected'), false);
    assert.equal(options[1].attributes['aria-checked'], 'true');

    const actions = [];
    const handleClick = new Script(`(${extractFunction(script, 'handleOptionClick', 'slide, button')})`)
        .runInNewContext({
            lockSelectedAnswer: selectedSlide => actions.push(['lock', selectedSlide.dataset.pendingAnswer]),
            selectAnswerOption: (selectedSlide, selectedButton) => {
                selectedSlide.dataset.pendingAnswer = selectedButton.dataset.option;
                selectedButton.setAttribute('aria-checked', 'true');
                actions.push(['select', selectedButton.dataset.option]);
            },
        });
    const clickSlide = { dataset: {} };
    const option = createOption('C');

    handleClick(clickSlide, option);
    handleClick(clickSlide, option);
    assert.deepEqual(actions, [['select', 'C'], ['lock', 'C']]);

    const duplicateValueSlide = { dataset: { pendingAnswer: 'same' } };
    const selectedDuplicate = createOption('same');
    selectedDuplicate.setAttribute('aria-checked', 'true');
    const unselectedDuplicate = createOption('same');
    handleClick(duplicateValueSlide, unselectedDuplicate);
    assert.deepEqual(actions.at(-1), ['select', 'same']);
    assert.doesNotMatch(extractFunction(script, 'lockSelectedAnswer', 'slide'), /setTimeout/);
});

test('locking disables options, marks the final choice, and dismisses the first-use hint', () => {
    const script = getScript();
    const options = [createOption('A'), createOption('B')];
    const calls = { checks: [], writes: [] };
    const hint = { classList: createClassList() };
    const lockAnswer = new Script(`(${extractFunction(script, 'lockSelectedAnswer', 'slide')})`)
        .runInNewContext({
            answers: {},
            firstQuestionLockHint: hint,
            lockHintStorageKey: 'quiz-lock-hint:student-1',
            window: {
                localStorage: {
                    setItem(key, value) {
                        calls.writes.push([key, value]);
                    },
                },
            },
            stopTimer() {
                calls.timerStopped = true;
            },
            checkAnswer(...args) {
                calls.checks.push(args);
            },
        });
    const slide = {
        dataset: { questionId: 'question-1', pendingAnswer: 'B' },
        querySelectorAll: () => options,
    };
        options[1].setAttribute('aria-checked', 'true');

    lockAnswer(slide);

    assert.equal(slide.dataset.locked, 'true');
    assert.equal(options[0].disabled, true);
    assert.equal(options[0].attributes['aria-disabled'], 'true');
    assert.equal(options[0].classList.contains('is-dimmed'), true);
    assert.equal(options[1].classList.contains('is-locked'), true);
    assert.equal(options[1].attributes['aria-description'], 'Locked in as your final answer');
    assert.equal(options[1].lockIcon.classList.contains('hidden'), false);
    assert.equal(hint.classList.contains('hidden'), true);
    assert.deepEqual(calls.writes, [['quiz-lock-hint:student-1', 'dismissed']]);
    assert.equal(calls.timerStopped, true);
    assert.equal(calls.checks.length, 1);
    assert.equal(calls.checks[0][1], 'B');
    assert.equal(calls.checks[0][2], false);

    lockAnswer(slide);
    assert.equal(calls.checks.length, 1);
});

test('quiz options expose radio state, first-use hint storage, and keyboard selection keys', () => {
    const script = getScript();

    assert.match(view, /role="radiogroup"/);
    assert.match(view, /role="radio" aria-checked="false" aria-disabled="false"/);
    assert.match(view, /Click again to lock in/);
    assert.doesNotMatch(view, /class="lock-answer/);
    assert.match(script, /window\.localStorage\.getItem\(lockHintStorageKey\)/);
    assert.match(script, /window\.localStorage\.setItem\(lockHintStorageKey, 'dismissed'\)/);
    assert.match(script, /ArrowRight', 'ArrowDown/);
    assert.match(script, /ArrowLeft', 'ArrowUp/);
    assert.match(script, /event\.key === 'Enter'[\s\S]*?lockSelectedAnswer\(slide\)/);
    assert.match(script, /answerLetter = \/\^\[a-d\]\$\/i/);
});
