import Alpine from 'alpinejs';

function initializeAuthNavigationFeedback() {
    const scope = document.querySelector('[data-auth-navigation-scope]');
    if (!scope) return;

    const startNavigationFeedback = (link) => {
        document.documentElement.classList.add('auth-navigation-pending');
        if (link) link.classList.add('auth-navigation-link-pending');
    };

    const isEligibleLinkActivation = (link, event) => {
        if (
            !link
            || event.button !== 0
            || event.metaKey
            || event.ctrlKey
            || event.shiftKey
            || event.altKey
            || link.hasAttribute('download')
            || (link.target && link.target !== '_self')
        ) {
            return false;
        }

        const destination = new URL(link.href, window.location.href);
        return destination.origin === window.location.origin
            && destination.href !== window.location.href;
    };

    const findNavigationLink = (target) => (
        target instanceof Element ? target.closest('a[data-auth-navigation]') : null
    );

    scope.addEventListener('pointerdown', (event) => {
        const link = findNavigationLink(event.target);
        if (isEligibleLinkActivation(link, event)) startNavigationFeedback(link);
    }, true);

    scope.addEventListener('click', (event) => {
        const link = findNavigationLink(event.target);
        if (isEligibleLinkActivation(link, event)) startNavigationFeedback(link);
    }, true);

    scope.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.matches('form[data-auth-request-form]')) return;

        if (
            form.classList.contains('auth-register-form')
            && scope.querySelector('[role="progressbar"]')?.getAttribute('aria-valuenow') !== '2'
        ) {
            return;
        }

        startNavigationFeedback(null);
        form.classList.add('auth-navigation-form-pending');

        const submitButton = event.submitter instanceof HTMLButtonElement
            ? event.submitter
            : form.querySelector('[data-auth-submit-button]');
        if (submitButton) {
            submitButton.dataset.authPreviousDisabled = String(submitButton.disabled);
            submitButton.disabled = true;
            submitButton.classList.add('auth-submit-pending');
            submitButton.setAttribute('aria-busy', 'true');
        }
    }, true);

    window.addEventListener('pageshow', () => {
        document.documentElement.classList.remove('auth-navigation-pending');
        scope.querySelectorAll('.auth-navigation-link-pending, .auth-navigation-form-pending, .auth-submit-pending')
            .forEach((element) => {
                element.classList.remove(
                    'auth-navigation-link-pending',
                    'auth-navigation-form-pending',
                    'auth-submit-pending',
                );
                if (element instanceof HTMLButtonElement) {
                    element.removeAttribute('aria-busy');
                    element.disabled = element.dataset.authPreviousDisabled === 'true';
                    delete element.dataset.authPreviousDisabled;
                }
            });
    });
}

async function initializeGuestPage() {
    if (document.querySelector('[x-data^="searchableSelect("]')) {
        await import('./searchable-select.js');
    }

    initializeAuthNavigationFeedback();

    if (window.matchMedia('(pointer: fine)').matches) {
        document.querySelector('[data-auth-autofocus]')?.focus({ preventScroll: true });
    }

    window.Alpine = Alpine;
    Alpine.start();
}

initializeGuestPage();
