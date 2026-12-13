// Public & shared site JS. UI widgets use native HTML/CSS specs (Invoker Commands commandfor/command,
// modal <dialog closedby="any">, Popover API, <details name>, CSS Anchor Positioning, :not(:placeholder-shown)
// floating labels, field-sizing, scroll-driven animations, ::file-selector-button, :hover lock icons).
// Admin-only scripts live in www/js/admin.js.
(() => {
    const qsa = (selector, root = document) => root.querySelectorAll(selector);

    // Show/hide password toggle (src/Auth/views/login.twig)
    qsa('[data-password-toggle]').forEach((btn) => {
        const input = document.getElementById(btn.dataset.passwordToggle);
        if (!input) return;
        btn.addEventListener('click', () => {
            const shown = input.type === 'password';
            input.type = shown ? 'text' : 'password';
            btn.setAttribute('aria-pressed', String(shown));
            btn.setAttribute('aria-label', shown ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
        });
    });

    // /event#firstname=...&lastname=...: an assistant that can't sign the person up gives this link, which fills
    // the form for them to send. Kept in the fragment so their name never reaches the server.
    const prefill = new URLSearchParams(location.hash.slice(1));
    if (prefill.has('firstname') || prefill.has('lastname')) {
        for (const name of ['firstname', 'lastname']) {
            const input = document.querySelector(`form[toolname] input[name="${name}"]`);
            if (input && prefill.has(name)) input.value = prefill.get(name).slice(0, 100);
        }
        history.replaceState(null, '', location.pathname + location.search);
    }

    // /event multi-person sign-up (src/Main/views/registerForm.twig): dynamic friend cards and mobile keyboard flow
    const registerForm = document.querySelector('.register-form');
    if (registerForm) {
        const guestsContainer = registerForm.querySelector('[data-register-guests]');
        const guestTemplate = registerForm.querySelector('[data-register-guest-template]');
        const addWrap = registerForm.querySelector('[data-register-add-wrap]');
        const addButton = registerForm.querySelector('[data-register-add]');
        const limitNote = registerForm.querySelector('[data-register-limit-note]');
        const submitLabel = registerForm.querySelector('[data-register-submit-label]');
        const legalPrefix = registerForm.querySelector('[data-register-legal-prefix]');
        const primaryLastname = registerForm.querySelector('#register-lastname');
        const maxGuests = parseInt(registerForm.dataset.maxGuests, 10) || 7;

        if (guestsContainer && guestTemplate && addWrap && addButton) {
            addWrap.hidden = false;

            const getCards = () => [...qsa('[data-register-guest]', guestsContainer)];

            function syncRegisterForm() {
                const cards = getCards();
                cards.forEach((card, i) => {
                    const num = i + 1;
                    const title = card.querySelector('[data-guest-title]');
                    const remove = card.querySelector('[data-register-remove]');
                    const firstLabel = card.querySelector('[data-guest-firstname-label]');
                    const firstInput = card.querySelector('[data-guest-firstname]');
                    const lastLabel = card.querySelector('[data-guest-lastname-label]');
                    const lastInput = card.querySelector('[data-guest-lastname]');

                    if (title) {
                        title.id = `register-guest-title-${num}`;
                        title.textContent = `Ami·e ${num}`;
                        card.setAttribute('aria-labelledby', title.id);
                    }
                    remove?.setAttribute('aria-label', `Retirer l’ami·e ${num}`);
                    if (firstInput) {
                        firstInput.id = `register-guest-firstname-${num}`;
                        firstInput.name = `guests[${i}][firstname]`;
                        if (firstLabel) {
                            firstLabel.htmlFor = firstInput.id;
                            firstLabel.textContent = `Prénom de l’ami·e ${num}`;
                        }
                    }
                    if (lastInput) {
                        lastInput.id = `register-guest-lastname-${num}`;
                        lastInput.name = `guests[${i}][lastname]`;
                        lastInput.setAttribute('enterkeyhint', i === cards.length - 1 ? 'done' : 'next');
                        if (lastLabel) {
                            lastLabel.htmlFor = lastInput.id;
                            lastLabel.textContent = `Nom de l’ami·e ${num}`;
                        }
                    }
                });

                primaryLastname?.setAttribute('enterkeyhint', cards.length ? 'next' : 'done');
                const total = 1 + cards.length;
                if (submitLabel) {
                    submitLabel.textContent = total > 1 ? `Inscrire ${total} personnes` : 'M’inscrire à l’événement';
                }
                if (legalPrefix) {
                    legalPrefix.textContent = total > 1
                        ? 'En nous inscrivant à cet événement, nous acceptons'
                        : 'En m’inscrivant à cet événement, j’accepte';
                }
                const atLimit = cards.length >= maxGuests;
                addButton.hidden = atLimit;
                if (limitNote) limitNote.hidden = !atLimit;
            }

            addButton.addEventListener('click', () => {
                if (getCards().length >= maxGuests) return;
                guestsContainer.appendChild(guestTemplate.content.cloneNode(true));
                syncRegisterForm();
                const newest = getCards().at(-1);
                newest?.querySelector('[data-guest-firstname]')?.focus();
                newest?.scrollIntoView({
                    block: 'nearest',
                    behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'
                });
            });

            guestsContainer.addEventListener('click', (e) => {
                const card = e.target.closest('[data-register-remove]')?.closest('[data-register-guest]');
                if (!card) return;
                const removedIndex = getCards().indexOf(card);
                card.remove();
                syncRegisterForm();
                const remaining = getCards();
                const target = remaining[removedIndex] || remaining[removedIndex - 1];
                (target?.querySelector('[data-guest-firstname]') || (!addButton.hidden ? addButton : primaryLastname))?.focus();
            });

            registerForm.addEventListener('keydown', (e) => {
                if (e.key !== 'Enter' || e.isComposing || e.keyCode === 229) return;
                if (!e.target.classList?.contains('register-input')) return;
                const inputs = [...qsa('.register-input', registerForm)];
                const next = inputs[inputs.indexOf(e.target) + 1];
                if (next) {
                    e.preventDefault();
                    next.focus();
                }
            });

            syncRegisterForm();
        }
    }

    // Sidenav drawer: native <dialog class="sidenav" closedby="any"> + commandfor/command handles open, close,
    // ::backdrop, inert background, Escape, and focus. Only close automatically on desktop breakpoint:
    matchMedia('(min-width: 993px)').addEventListener('change', (e) => {
        if (e.matches) qsa('dialog.sidenav[open]').forEach((d) => d.close());
    });

    // Dialogs: native <dialog> + commandfor/command handles triggers, closing, top layer, Escape, and focus return.
    // Safari fallback for closedby="any" light-dismiss:
    if (window.HTMLDialogElement && !('closedBy' in HTMLDialogElement.prototype)) {
        const outside = (e, d) => {
            const r = d.getBoundingClientRect();
            return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
        };
        qsa('dialog[closedby="any"]').forEach((dialog) => {
            let pressedOutside = false;
            dialog.addEventListener('pointerdown', (e) => { pressedOutside = dialog.open && outside(e, dialog); });
            dialog.addEventListener('pointerup', (e) => { if (pressedOutside && dialog.open && outside(e, dialog)) dialog.close(); });
        });
    }

    // Links inside a dialog that also close it when clicked (e.g. calendar download links after sign-up)
    document.addEventListener('click', (e) => {
        e.target.closest('a[data-close-modal]')?.closest('dialog[open]')?.close();
    });

    // Auto-open modal on load (e.g. post-signup calendar prompt on /event): native `open` is non-modal
    document.querySelector('dialog.modal[data-open-on-load]')?.showModal();

    // Instagram / Facebook in-app browser calendar escape hatch (views/inAppBrowser.twig)
    const inAppHelp = document.getElementById('inAppBrowser');
    if (inAppHelp && /Instagram|FBAN|FBAV|FB_IAB/.test(navigator.userAgent)) {
        let leftApp = false;
        let helpTimer = null;
        const leaveApp = () => { leftApp = true; };
        const inRealBrowser = (url) => /iPhone|iPad|iPod/.test(navigator.userAgent)
            ? url.replace(/^(https?):/, 'x-safari-$1:')
            : url.replace(/^(https?):\/\/(.*)$/, 'intent://$2#Intent;scheme=$1;end');

        addEventListener('blur', leaveApp);
        document.addEventListener('visibilitychange', leaveApp);
        document.addEventListener('click', (e) => {
            const link = e.target.closest('a[href$=".ics"], a[href^="webcal:"], a[href^="https://calendar.google.com/"]');
            if (!link) return;
            e.preventDefault();
            leftApp = false;
            location.href = inRealBrowser(link.protocol === 'webcal:' ? location.href.split('#')[0] : link.href);
            clearTimeout(helpTimer);
            helpTimer = setTimeout(() => { if (!leftApp && !inAppHelp.open) inAppHelp.showModal(); }, 1500);
        });

        const copyLink = inAppHelp.querySelector('.in-app-copy');
        copyLink?.addEventListener('click', () => {
            navigator.clipboard.writeText(location.href).then(() => { copyLink.textContent = 'Lien copié'; }, () => {});
        });
    }

    // Sync aria-invalid with CSS :user-invalid so screen readers announce invalid state only after interaction,
    // without overwriting server-rendered aria-invalid="true" states.
    if (window.CSS && CSS.supports('selector(:user-invalid)')) {
        const fieldSel = 'input:not([type=hidden]), select, textarea';
        const flaggedFields = new WeakSet();
        const syncAriaInvalid = (field) => {
            if (!field?.matches?.(fieldSel)) return;
            if (field.matches(':user-invalid')) {
                field.setAttribute('aria-invalid', 'true');
                flaggedFields.add(field);
            } else if (flaggedFields.has(field) || field.getAttribute('aria-invalid') !== 'true') {
                field.setAttribute('aria-invalid', 'false');
                flaggedFields.delete(field);
            }
        };
        qsa(fieldSel).forEach(syncAriaInvalid);
        for (const evt of ['blur', 'change', 'invalid']) {
            document.addEventListener(evt, (e) => syncAriaInvalid(e.target), true);
        }
        document.addEventListener('input', (e) => e.target?.hasAttribute?.('aria-invalid') && syncAriaInvalid(e.target));
        document.addEventListener('reset', (e) => setTimeout(() => [...(e.target?.elements || [])].forEach(syncAriaInvalid)), true);
    }
})();
