export function resolveQuizAnswerClick(pendingAnswer, clickedAnswer) {
    if (pendingAnswer === clickedAnswer) {
        return { action: 'confirm', pendingAnswer: null };
    }

    return { action: 'select', pendingAnswer: clickedAnswer };
}
