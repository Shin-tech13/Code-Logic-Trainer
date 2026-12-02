import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { Script } from 'node:vm';
import test from 'node:test';

const view = await readFile(new URL('../resources/views/student/play.blade.php', import.meta.url), 'utf8');
const scriptMatch = view.match(/<script>([\s\S]*?)<\/script>/);

test('quiz play inline script parses and retains answer option selection', () => {
    assert.ok(scriptMatch, 'quiz play view should contain its interaction script');

    const script = scriptMatch[1]
        .replace('@json($secondsPerQuestion)', '30')
        .replace('@json($timerEnabled)', 'false')
        .replace(String.raw`@json(\App\Http\Controllers\StudentQuizController::TIMEOUT_ANSWER)`, '"__timeout__"')
        .replace('@js($session->dart_mode)', '"none"')
        .replace('@json((int) $session->node_bonus)', '0')
        .replace('@json($session->bonus_pending)', 'false')
        .replace('@json((int) $session->score)', '0')
        .replace(/\{\{\s*route\([^}]+\)\s*\}\}/g, '/test-route')
        .replace('{{ csrf_token() }}', 'test-token');

    assert.match(script, /button\.addEventListener\('click', function\(\)/);
    assert.match(script, /slide\.dataset\.pendingAnswer = this\.dataset\.option/);
    assert.match(script, /classList\.toggle\('is-selected', selected\)/);
    assert.doesNotThrow(() => new Script(script));
});
