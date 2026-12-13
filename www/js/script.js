// The site's widgets, on the public pages (views/layout.twig loads this after the first paint) and in the admin.
// They replace Materialize's scripts and jQuery with no library: the markup and classes stay the ones Materialize's
// CSS styles (www/css/base.css, whose last section holds the states set here).
(function () {
    function all(selector, root) {
        return Array.prototype.slice.call((root || document).querySelectorAll(selector));
    }

    // Admin dark mode (admin-dark.css): defaults to the system preference (<meta name="color-scheme" content="light dark">).
    // Toggling to the opposite of the OS stores an explicit override; toggling back to match the OS removes it so the
    // page follows future OS changes again. Also reacts to live OS switches and cross-tab storage updates.
    var darkMedia = window.matchMedia && matchMedia('(prefers-color-scheme: dark)');

    function systemTheme() {
        return darkMedia && darkMedia.matches ? 'dark' : 'light';
    }

    function storedTheme() {
        try {
            var value = localStorage.getItem('admin-theme');
            return value === 'dark' || value === 'light' ? value : null;
        } catch (e) {
            return null;
        }
    }

    function applyAdminTheme(override, notify) {
        var resolved = override || systemTheme();
        document.documentElement.setAttribute('data-theme', resolved);
        var scheme = document.querySelector('meta[name="color-scheme"]');
        if (scheme) {
            scheme.content = override || 'light dark';
        }
        var dark = resolved === 'dark';
        all('.theme-toggle[aria-pressed]').forEach(function (button) {
            button.setAttribute('aria-pressed', String(dark));
        });
        if (notify) {
            document.dispatchEvent(new CustomEvent('admin-theme', {detail: resolved}));
        }
    }

    if (document.body.classList.contains('admin')) {
        applyAdminTheme(storedTheme(), false);
        all('.theme-toggle').forEach(function (button) {
            button.addEventListener('click', function () {
                var current = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
                var target = current === 'dark' ? 'light' : 'dark';
                var override = target === systemTheme() ? null : target;
                try {
                    if (override) {
                        localStorage.setItem('admin-theme', override);
                    } else {
                        localStorage.removeItem('admin-theme');
                    }
                } catch (e) {
                }
                applyAdminTheme(override, true);
            });
        });
        if (darkMedia && darkMedia.addEventListener) {
            darkMedia.addEventListener('change', function () {
                if (!storedTheme()) {
                    applyAdminTheme(null, true);
                }
            });
        }
        window.addEventListener('storage', function (event) {
            if (event.key === 'admin-theme') {
                applyAdminTheme(storedTheme(), true);
            }
        });
    }

    // Show/hide password toggle (src/Auth/views/login.twig)
    all('[data-password-toggle]').forEach(function (button) {
        var input = document.getElementById(button.dataset.passwordToggle);
        if (!input) {
            return;
        }
        button.addEventListener('click', function () {
            var shown = input.type === 'password';
            input.type = shown ? 'text' : 'password';
            button.setAttribute('aria-pressed', String(shown));
            button.setAttribute('aria-label', shown ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
        });
    });

    // /event#firstname=...&lastname=...: an assistant that can't sign the person up gives this link, which fills the form
    // for them to send. In the fragment, so that their name doesn't reach the server
    var prefill = new URLSearchParams(location.hash.slice(1));
    if (prefill.has('firstname') || prefill.has('lastname')) {
        ['firstname', 'lastname'].forEach(function (name) {
            var input = document.querySelector('form[toolname] input[name="' + name + '"]');
            if (input && prefill.has(name)) {
                input.value = prefill.get(name).slice(0, 100);
            }
        });
        history.replaceState(null, '', location.pathname + location.search);
    }

    // /event multi-person sign-up (src/Main/views/registerForm.twig): adds/removes friend cards and keeps mobile keyboard flow smooth
    var registerForm = document.querySelector('.register-form');
    if (registerForm) {
        var guestsContainer = registerForm.querySelector('[data-register-guests]');
        var guestTemplate = registerForm.querySelector('[data-register-guest-template]');
        var addWrap = registerForm.querySelector('[data-register-add-wrap]');
        var addButton = registerForm.querySelector('[data-register-add]');
        var limitNote = registerForm.querySelector('[data-register-limit-note]');
        var submitLabel = registerForm.querySelector('[data-register-submit-label]');
        var legalPrefix = registerForm.querySelector('[data-register-legal-prefix]');
        var primaryLastname = registerForm.querySelector('#register-lastname');
        var maxGuests = parseInt(registerForm.dataset.maxGuests, 10) || 7;

        if (guestsContainer && guestTemplate && addWrap && addButton) {
            addWrap.hidden = false;

            function syncRegisterForm() {
                var cards = all('[data-register-guest]', guestsContainer);
                cards.forEach(function (card, index) {
                    var num = index + 1;
                    var title = card.querySelector('[data-guest-title]');
                    var remove = card.querySelector('[data-register-remove]');
                    var firstLabel = card.querySelector('[data-guest-firstname-label]');
                    var firstInput = card.querySelector('[data-guest-firstname]');
                    var lastLabel = card.querySelector('[data-guest-lastname-label]');
                    var lastInput = card.querySelector('[data-guest-lastname]');

                    if (title) {
                        title.id = 'register-guest-title-' + num;
                        title.textContent = 'Ami·e ' + num;
                        card.setAttribute('aria-labelledby', title.id);
                    }
                    if (remove) {
                        remove.setAttribute('aria-label', 'Retirer l’ami·e ' + num);
                    }
                    if (firstInput) {
                        firstInput.id = 'register-guest-firstname-' + num;
                        firstInput.name = 'guests[' + index + '][firstname]';
                    }
                    if (firstLabel && firstInput) {
                        firstLabel.htmlFor = firstInput.id;
                        firstLabel.textContent = 'Prénom de l’ami·e ' + num;
                    }
                    if (lastInput) {
                        lastInput.id = 'register-guest-lastname-' + num;
                        lastInput.name = 'guests[' + index + '][lastname]';
                        lastInput.setAttribute('enterkeyhint', index === cards.length - 1 ? 'done' : 'next');
                    }
                    if (lastLabel && lastInput) {
                        lastLabel.htmlFor = lastInput.id;
                        lastLabel.textContent = 'Nom de l’ami·e ' + num;
                    }
                });

                if (primaryLastname) {
                    primaryLastname.setAttribute('enterkeyhint', cards.length > 0 ? 'next' : 'done');
                }

                var total = 1 + cards.length;
                if (submitLabel) {
                    submitLabel.textContent = total > 1
                        ? 'Inscrire ' + total + ' personnes'
                        : 'M’inscrire à l’événement';
                }
                if (legalPrefix) {
                    legalPrefix.textContent = total > 1
                        ? 'En nous inscrivant à cet événement, nous acceptons'
                        : 'En m’inscrivant à cet événement, j’accepte';
                }

                var atLimit = cards.length >= maxGuests;
                addButton.hidden = atLimit;
                if (limitNote) {
                    limitNote.hidden = !atLimit;
                }
            }

            addButton.addEventListener('click', function () {
                if (all('[data-register-guest]', guestsContainer).length >= maxGuests) {
                    return;
                }
                var fragment = guestTemplate.content.cloneNode(true);
                guestsContainer.appendChild(fragment);
                syncRegisterForm();

                var cards = all('[data-register-guest]', guestsContainer);
                var newest = cards[cards.length - 1];
                var firstInput = newest && newest.querySelector('[data-guest-firstname]');
                if (firstInput) {
                    firstInput.focus();
                    var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                    newest.scrollIntoView({block: 'nearest', behavior: reducedMotion ? 'auto' : 'smooth'});
                }
            });

            guestsContainer.addEventListener('click', function (event) {
                var button = event.target.closest('[data-register-remove]');
                if (!button) {
                    return;
                }
                var card = button.closest('[data-register-guest]');
                if (!card) {
                    return;
                }
                var cardsBefore = all('[data-register-guest]', guestsContainer);
                var removedIndex = cardsBefore.indexOf(card);
                card.remove();
                syncRegisterForm();

                var remaining = all('[data-register-guest]', guestsContainer);
                var target = remaining[removedIndex] || remaining[removedIndex - 1];
                var focusEl = target ? target.querySelector('[data-guest-firstname]') : (!addButton.hidden ? addButton : primaryLastname);
                if (focusEl) {
                    focusEl.focus();
                }
            });

            // Mobile/desktop keyboard flow: Enter moves to the next name field until the very last field submits
            registerForm.addEventListener('keydown', function (event) {
                if (event.key !== 'Enter' || event.isComposing || event.keyCode === 229) {
                    return;
                }
                var target = event.target;
                if (!target || !target.classList || !target.classList.contains('register-input')) {
                    return;
                }
                var inputs = all('.register-input', registerForm);
                var index = inputs.indexOf(target);
                if (index > -1 && index < inputs.length - 1) {
                    event.preventDefault();
                    inputs[index + 1].focus();
                }
            });

            syncRegisterForm();
        }
    }

    // The menus' link to the page we're on says so to screen readers, as its highlight does on screen
    all('nav li.active > a, .sidenav li.active > a').forEach(function (link) {
        if (!link.hasAttribute('aria-current') && !link.classList.contains('dropdown-trigger')) {
            link.setAttribute('aria-current', 'page');
        }
    });

    // Elements made into buttons with role="button" (collapsible headers, card reveals) work with Enter and Space
    document.addEventListener('keydown', function (event) {
        var target = event.target;
        if ((event.key === 'Enter' || event.key === ' ') && target.getAttribute && target.getAttribute('role') === 'button'
            && !/^(BUTTON|A|INPUT|TEXTAREA|SELECT)$/.test(target.tagName)) {
            event.preventDefault();
            target.click();
        }
    });

    // Side menu on phones and tablets: the menu button opens it, a click beside it, the Close button, or Escape closes it.
    // Marks the rest of the page inert while open instead of locking root overflow (which shifts the layout).
    all('.sidenav-trigger[data-target]').forEach(function (trigger) {
        var menu = document.getElementById(trigger.dataset.target);
        if (!menu) {
            return;
        }
        var overlay = document.createElement('div');
        overlay.className = 'sidenav-overlay';
        document.body.appendChild(overlay);
        trigger.setAttribute('aria-expanded', 'false');
        var closeButton = menu.querySelector('.sidenav-close');

        var openedByKeyboard = false;

        function setOpen(open, restoreFocus) {
            menu.classList.toggle('open', open);
            overlay.classList.toggle('open', open);
            trigger.setAttribute('aria-expanded', String(open));
            all('body > header, body > main, body > footer').forEach(function (landmark) {
                landmark.inert = open;
            });
            if (!open && restoreFocus) {
                trigger.focus();
            }
        }

        trigger.addEventListener('click', function (event) {
            event.preventDefault();
            openedByKeyboard = event.detail === 0;
            setOpen(true);
            var target = closeButton || menu.querySelector('a, button');
            if (target) {
                target.focus();
            }
        });
        if (closeButton) {
            closeButton.addEventListener('click', function (event) {
                setOpen(false, openedByKeyboard || event.detail === 0);
            });
        }
        overlay.addEventListener('click', function () {
            setOpen(false, openedByKeyboard);
        });
        // Tabbing out of the open menu closes it, rather than leaving focus on the page hidden behind the overlay
        menu.addEventListener('focusout', function (event) {
            if (menu.classList.contains('open') && event.relatedTarget && !menu.contains(event.relatedTarget)) {
                setOpen(false);
            }
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && menu.classList.contains('open')) {
                setOpen(false, true);
            }
        });
        // The top menu takes over on wide screens
        window.addEventListener('resize', function () {
            if (window.innerWidth > 992 && menu.classList.contains('open')) {
                setOpen(false);
            }
        });
    });

    // Dropdown menus (the admin's "Paramètres"): open over their link on click, close on a click elsewhere
    all('.dropdown-trigger[data-target]').forEach(function (trigger) {
        var menu = document.getElementById(trigger.dataset.target);
        if (!menu) {
            return;
        }
        trigger.after(menu);
        trigger.setAttribute('aria-haspopup', 'true');
        trigger.setAttribute('aria-expanded', 'false');

        function setOpen(open) {
            menu.classList.toggle('open', open);
            trigger.setAttribute('aria-expanded', String(open));
        }

        trigger.addEventListener('click', function (event) {
            event.preventDefault();
            event.stopPropagation();
            setOpen(!menu.classList.contains('open'));
            var link = menu.querySelector('a');
            if (link && menu.classList.contains('open')) {
                link.focus();
            }
        });
        document.addEventListener('click', function (event) {
            if (!menu.contains(event.target)) {
                setOpen(false);
            }
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && menu.classList.contains('open')) {
                setOpen(false);
                trigger.focus();
            }
        });
    });

    // Parallax headers: CSS scroll-driven animations handle this on the compositor in supporting browsers (style.css).
    // This JS path runs only as a fallback when scroll-driven animations aren't supported, and pauses when off-screen.
    var parallaxImages = all('.parallax-container .parallax img');
    var reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    var nativeScrollTimeline = window.CSS && CSS.supports('(animation-timeline: view()) and (animation-range: entry)');
    if (parallaxImages.length && !nativeScrollTimeline) {
        var updateParallax = function () {
            var windowHeight = window.innerHeight;
            // All the sizes are read before any image moves: reading one after moving another makes the browser lay the
            // page out again for each image
            parallaxImages.map(function (image) {
                var container = image.closest('.parallax-container');
                var containerHeight = container.offsetHeight || 500;
                var top = container.getBoundingClientRect().top;
                // base.css holds the photo by its top: 0 shows its bottom, which is all that a visitor who asked for
                // less motion sees, and 1 its top
                var scrolled = reducedMotion.matches ? 0 : (windowHeight - top) / (containerHeight + windowHeight);
                if (reducedMotion.matches || (top + containerHeight > 0 && top < windowHeight)) {
                    return 'translate3d(-50%, ' + (containerHeight - image.offsetHeight) * (1 - scrolled) + 'px, 0)';
                }
            }).forEach(function (transform, index) {
                if (transform) {
                    parallaxImages[index].style.transform = transform;
                }
            });
        };
        var parallaxFrame = null;
        var requestParallax = function () {
            if (parallaxFrame === null) {
                parallaxFrame = requestAnimationFrame(function () {
                    parallaxFrame = null;
                    updateParallax();
                });
            }
        };
        var scrollListening = false;
        var setScrollListening = function (on) {
            if (on === scrollListening) {
                return;
            }
            scrollListening = on;
            if (on) {
                window.addEventListener('scroll', requestParallax, {passive: true});
            } else {
                window.removeEventListener('scroll', requestParallax);
            }
        };
        if (window.IntersectionObserver) {
            var visibleCount = 0;
            var parallaxObserver = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    visibleCount += entry.isIntersecting ? 1 : -1;
                });
                setScrollListening(visibleCount > 0);
            });
            parallaxImages.forEach(function (image) {
                parallaxObserver.observe(image.closest('.parallax-container'));
            });
        } else {
            setScrollListening(true);
        }
        window.addEventListener('resize', requestParallax);
        reducedMotion.addEventListener('change', requestParallax);
        // The header grows when its fonts arrive or a message opens: the photo follows without a scroll
        if (window.ResizeObserver) {
            var parallaxResize = new ResizeObserver(requestParallax);
            parallaxImages.forEach(function (image) {
                parallaxResize.observe(image.closest('.parallax-container'));
            });
        }
        parallaxImages.forEach(function (image) {
            image.addEventListener('load', requestParallax);
        });
        updateParallax();
    }

    // Tooltips (data-tooltip, above their element, or below with data-position="bottom"). Promotes to the top layer via
    // popover="hint" where supported, stays open while the pointer is over the tooltip (WCAG 1.4.13 hoverable), and
    // links via aria-describedby when the tooltip adds information beyond the trigger's accessible name.
    var tooltip = null;
    var tooltipHideTimer = null;
    var tooltipTrigger = null;

    function cancelTooltipHide() {
        clearTimeout(tooltipHideTimer);
    }

    function scheduleTooltipHide() {
        clearTimeout(tooltipHideTimer);
        tooltipHideTimer = setTimeout(hideTooltip, 120);
    }

    function showTooltip(element) {
        cancelTooltipHide();
        if (!tooltip) {
            tooltip = document.createElement('div');
            tooltip.id = 'site-tooltip';
            tooltip.className = 'material-tooltip';
            tooltip.setAttribute('role', 'tooltip');
            if (typeof tooltip.showPopover === 'function') {
                tooltip.setAttribute('popover', 'hint');
                if (tooltip.popover !== 'hint') {
                    tooltip.setAttribute('popover', 'manual');
                }
            }
            tooltip.appendChild(document.createElement('div')).className = 'tooltip-content';
            tooltip.addEventListener('mouseenter', cancelTooltipHide);
            tooltip.addEventListener('mouseleave', scheduleTooltipHide);
            document.body.appendChild(tooltip);
        }
        if (tooltipTrigger && tooltipTrigger !== element && tooltipTrigger.dataset.tooltipDescribedby) {
            tooltipTrigger.removeAttribute('aria-describedby');
            delete tooltipTrigger.dataset.tooltipDescribedby;
        }
        tooltipTrigger = element;
        var content = tooltip.firstChild;
        content.textContent = '';
        element.dataset.tooltip.split(/<br\s*\/?>/i).forEach(function (line, index) {
            if (index > 0) {
                content.appendChild(document.createElement('br'));
            }
            content.appendChild(document.createTextNode(line));
        });
        var triggerName = (element.getAttribute('aria-label') || element.textContent || '').replace(/\s+/g, ' ').trim().toLowerCase();
        var tooltipText = content.textContent.replace(/\s+/g, ' ').trim().toLowerCase();
        if (!element.hasAttribute('aria-describedby') && tooltipText && tooltipText !== triggerName) {
            element.setAttribute('aria-describedby', tooltip.id);
            element.dataset.tooltipDescribedby = '1';
        }
        if (typeof tooltip.showPopover === 'function') {
            try {
                if (!tooltip.matches(':popover-open')) {
                    tooltip.showPopover();
                }
            } catch (e) {
            }
        }
        var rect = element.getBoundingClientRect();
        var top = element.dataset.position === 'bottom' ? rect.bottom + 20 : rect.top - tooltip.offsetHeight;
        var left = rect.left + (rect.width - tooltip.offsetWidth) / 2;
        left = Math.max(2, Math.min(left, document.documentElement.clientWidth - tooltip.offsetWidth - 2));
        if (typeof tooltip.showPopover === 'function') {
            tooltip.style.top = top + 'px';
            tooltip.style.left = left + 'px';
        } else {
            tooltip.style.top = (top + window.scrollY) + 'px';
            tooltip.style.left = (left + window.scrollX) + 'px';
        }
        tooltip.classList.add('open');
    }

    function hideTooltip() {
        cancelTooltipHide();
        if (tooltipTrigger && tooltipTrigger.dataset.tooltipDescribedby) {
            tooltipTrigger.removeAttribute('aria-describedby');
            delete tooltipTrigger.dataset.tooltipDescribedby;
        }
        tooltipTrigger = null;
        if (tooltip) {
            tooltip.classList.remove('open');
            if (typeof tooltip.hidePopover === 'function' && tooltip.matches(':popover-open')) {
                try {
                    tooltip.hidePopover();
                } catch (e) {
                }
            }
        }
    }

    all('.tooltipped[data-tooltip]').forEach(function (element) {
        element.addEventListener('mouseenter', function () {
            showTooltip(element);
        });
        element.addEventListener('focus', function () {
            showTooltip(element);
        });
        element.addEventListener('mouseleave', scheduleTooltipHide);
        element.addEventListener('blur', hideTooltip);
    });
    // Escape hides it without moving the mouse or the focus (WCAG 1.4.13)
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            hideTooltip();
        }
    });

    // Forms that delete something ask first: <form data-confirm="question">. Not an onsubmit attribute, which the
    // Content-Security-Policy blocks (ContentSecurityPolicyMiddleware)
    document.addEventListener('submit', function (event) {
        var question = event.target.dataset && event.target.dataset.confirm;
        if (question && !confirm(question)) {
            event.preventDefault();
        }
    });

    // Modals: native <dialog class="modal"> opened with showModal() so the browser handles the top layer, ::backdrop,
    // inert page, Escape, focus return, and closedby="any" light-dismiss (with a pointer fallback for Safari).
    all('dialog.modal').forEach(function (modal, index) {
        var heading = modal.querySelector('h1, h2, h3, h4, h5, h6');
        if (heading && !modal.hasAttribute('aria-labelledby') && !modal.hasAttribute('aria-label')) {
            heading.id = heading.id || 'modal-title-' + index;
            modal.setAttribute('aria-labelledby', heading.id);
        }
    });

    if (window.HTMLDialogElement && !('closedBy' in HTMLDialogElement.prototype)) {
        var outsideDialog = function (event, dialog) {
            var rect = dialog.getBoundingClientRect();
            return event.clientX < rect.left || event.clientX > rect.right
                || event.clientY < rect.top || event.clientY > rect.bottom;
        };
        all('dialog[closedby="any"]').forEach(function (dialog) {
            var pressedOutside = false;
            dialog.addEventListener('pointerdown', function (event) {
                pressedOutside = outsideDialog(event, dialog);
            });
            dialog.addEventListener('pointerup', function (event) {
                if (pressedOutside && outsideDialog(event, dialog)) {
                    dialog.close();
                }
            });
        });
    }

    function showModal(modal) {
        all('dialog.modal[open]').forEach(function (other) {
            if (other !== modal) {
                other.close();
            }
        });
        if (typeof modal.showModal === 'function') {
            if (!modal.open) {
                modal.showModal();
            }
        } else {
            modal.show();
        }
    }

    document.addEventListener('click', function (event) {
        // A link with data-close-modal closes its dialog, and still opens: what the dialog was there for is done
        var closing = event.target.closest('a[data-close-modal]');
        if (closing) {
            var owner = closing.closest('dialog.modal[open]');
            if (owner) {
                owner.close();
            }
        }
        var trigger = event.target.closest('.modal-trigger');
        var targetSelector = trigger && (trigger.getAttribute('href') || (trigger.dataset.target ? '#' + trigger.dataset.target : ''));
        var modal = targetSelector && document.querySelector(targetSelector);
        if (modal && modal.tagName === 'DIALOG') {
            event.preventDefault();
            showModal(modal);
            return;
        }
        var close = event.target.closest('dialog.modal .modal-close');
        if (close && close.type !== 'submit') {
            event.preventDefault();
            var dialog = close.closest('dialog.modal');
            if (dialog) {
                dialog.close();
            }
        }
    });

    // A dialog the page shows on its own, like the one after a sign-up on /event: data-open-on-load
    var onLoad = document.querySelector('dialog.modal[data-open-on-load]');
    if (onLoad) {
        showModal(onLoad);
    }

    // Instagram's and Facebook's own browser don't hand a .ics file or a webcal: link over to the phone, and Google
    // refuses to sign in there: a tap on "add to my calendar" does nothing. The tap opens the link in the phone's real
    // browser instead. The apps can block that too: if the page is still on screen shortly after, #inAppBrowser says how
    // to do it by hand
    var inAppHelp = document.getElementById('inAppBrowser');
    if (inAppHelp && /Instagram|FBAN|FBAV|FB_IAB/.test(navigator.userAgent)) {
        var leftApp = false;
        var helpTimer = null;
        var leaveApp = function () {
            leftApp = true;
        };
        // These apps only run on phones and tablets: Safari's own scheme on iOS, an Android intent otherwise
        var inRealBrowser = function (url) {
            return /iPhone|iPad|iPod/.test(navigator.userAgent)
                ? url.replace(/^(https?):/, 'x-safari-$1:')
                : url.replace(/^(https?):\/\/(.*)$/, 'intent://$2#Intent;scheme=$1;end');
        };

        window.addEventListener('blur', leaveApp);
        document.addEventListener('visibilitychange', leaveApp);
        document.addEventListener('click', function (event) {
            var link = event.target.closest('a[href$=".ics"], a[href^="webcal:"], a[href^="https://calendar.google.com/"]');
            if (!link) {
                return;
            }
            event.preventDefault();
            leftApp = false;
            // A browser can't be sent to a webcal: link from here: it gets this page, whose button then subscribes
            window.location.href = inRealBrowser(link.protocol === 'webcal:' ? window.location.href.split('#')[0] : link.href);
            clearTimeout(helpTimer);
            helpTimer = setTimeout(function () {
                if (!leftApp) {
                    showModal(inAppHelp);
                }
            }, 1500);
        });

        var copyLink = inAppHelp.querySelector('.in-app-copy');
        copyLink.addEventListener('click', function () {
            navigator.clipboard.writeText(window.location.href).then(function () {
                copyLink.textContent = 'Lien copié';
            }, function () {
            });
        });
    }

    // /admin/statistics/names: an answer is saved at once and its row leaves the list. Once it's empty, or if the server
    // can't place an answer (a pair changed by an earlier one), the page reloads with the next pairs
    var namePairs = document.getElementById('name-pairs');
    if (namePairs) {
        var pairsLeft = document.getElementById('name-pairs-left');
        namePairs.addEventListener('submit', function (event) {
            var form = event.target;
            event.preventDefault();
            form.classList.add('saving');
            fetch(form.action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {'X-Requested-With': 'fetch'},
                body: new URLSearchParams(new FormData(form, event.submitter))
            }).then(function (response) {
                var next = form.nextElementSibling;
                if (response.status !== 204 || !namePairs.querySelector('.name-pair:not(.saving)')) {
                    window.location.reload();
                    return;
                }
                form.remove();
                pairsLeft.textContent = Number(pairsLeft.textContent) - 1;
                if (next) {
                    next.querySelector('button').focus();
                }
            }, function () {
                window.location.reload();
            });
        });

        var groupSure = document.querySelector('.name-pairs-sure');
        if (groupSure) {
            groupSure.addEventListener('submit', function (event) {
                if (!window.confirm('Regrouper toutes ces paires ? Chaque choix pourra être annulé en bas de la page.')) {
                    event.preventDefault();
                }
            });
        }
    }

    // Exclusive <details name="..."> fallback for browsers without native <details name> support
    if (window.HTMLDetailsElement && !Object.prototype.hasOwnProperty.call(HTMLDetailsElement.prototype, 'name')) {
        document.addEventListener('toggle', function (event) {
            var details = event.target;
            if (!(details instanceof HTMLDetailsElement) || !details.open || !details.hasAttribute('name')) {
                return;
            }
            var group = CSS.escape(details.getAttribute('name'));
            all('details[name="' + group + '"]').forEach(function (other) {
                if (other !== details) {
                    other.open = false;
                }
            });
        }, true);
    }

    // Cards whose .activator shows their .card-reveal, closed by its title. Native <button> elements keep their own
    // semantics; any non-button fallback still gets role="button" and keyboard support.
    all('.card').forEach(function (card) {
        var reveal = card.querySelector('.card-reveal');
        var activators = all('.activator', card);
        var title = reveal && reveal.querySelector('.card-title');
        if (!reveal || !activators.length) {
            return;
        }
        var opener = activators[activators.length - 1];
        if (opener.tagName !== 'BUTTON') {
            opener.setAttribute('role', 'button');
            opener.tabIndex = 0;
        }
        opener.setAttribute('aria-expanded', 'false');
        if (title && title.tagName !== 'BUTTON') {
            title.setAttribute('role', 'button');
            title.tabIndex = 0;
        }
    });
    document.addEventListener('click', function (event) {
        var card = event.target.closest('.card');
        var reveal = card && card.querySelector('.card-reveal');
        if (!reveal) {
            return;
        }
        var opener = card.querySelector('.activator[aria-expanded]');
        if (event.target.closest('.activator')) {
            card.style.overflow = 'hidden';
            reveal.classList.add('open');
            if (opener) {
                opener.setAttribute('aria-expanded', 'true');
            }
            var title = reveal.querySelector('.card-title');
            if (title && event.detail === 0) {
                title.focus();
            }
        } else if (event.target.closest('.card-reveal .card-title')) {
            reveal.classList.remove('open');
            card.style.overflow = '';
            if (opener) {
                opener.setAttribute('aria-expanded', 'false');
                if (event.detail === 0) {
                    opener.focus();
                }
            }
        }
    });

    // Synchronize aria-invalid with CSS :user-invalid so screen readers announce invalid state only after interaction,
    // without overwriting server-rendered aria-invalid="true" states.
    if (window.CSS && CSS.supports('selector(:user-invalid)')) {
        var flaggedFields = new WeakSet();
        var syncAriaInvalid = function (field) {
            if (!field || !field.matches || !field.matches('input:not([type=hidden]), select, textarea')) {
                return;
            }
            if (field.matches(':user-invalid')) {
                field.setAttribute('aria-invalid', 'true');
                flaggedFields.add(field);
            } else if (flaggedFields.has(field) || field.getAttribute('aria-invalid') !== 'true') {
                field.setAttribute('aria-invalid', 'false');
                flaggedFields.delete(field);
            }
        };
        all('input:not([type=hidden]), select, textarea').forEach(syncAriaInvalid);
        document.addEventListener('blur', function (event) { syncAriaInvalid(event.target); }, true);
        document.addEventListener('change', function (event) { syncAriaInvalid(event.target); }, true);
        document.addEventListener('input', function (event) {
            if (event.target && event.target.hasAttribute && event.target.hasAttribute('aria-invalid')) {
                syncAriaInvalid(event.target);
            }
        });
        document.addEventListener('invalid', function (event) { syncAriaInvalid(event.target); }, true);
        document.addEventListener('reset', function (event) {
            var form = event.target;
            setTimeout(function () {
                if (form && form.elements) {
                    Array.prototype.forEach.call(form.elements, syncAriaInvalid);
                }
            });
        }, true);
    }

    // Text fields: their label moves up while they're focused or filled
    var textFields = 'input[type=text], input[type=password], input[type=email], input[type=url], input[type=tel], '
        + 'input[type=number], input[type=search], textarea';

    function updateLabel(field, focused) {
        var label = field.parentElement.querySelector(':scope > label');
        if (label) {
            label.classList.toggle('active', focused || field.value.length > 0 || field.hasAttribute('placeholder')
                || field.autofocus || (field.validity && field.validity.badInput));
        }
    }

    all(textFields).forEach(function (field) {
        updateLabel(field, field === document.activeElement);
    });
    document.addEventListener('focusin', function (event) {
        if (event.target.matches(textFields)) {
            updateLabel(event.target, true);
        }
    });
    document.addEventListener('focusout', function (event) {
        if (event.target.matches(textFields)) {
            updateLabel(event.target, false);
        }
    });
    // Filled in by the browser
    document.addEventListener('change', function (event) {
        if (event.target.matches(textFields)) {
            updateLabel(event.target, event.target === document.activeElement);
        }
    });

    // Text areas grow with their text, where the browser can't do it alone (field-sizing in base.css)
    if (!(window.CSS && CSS.supports('field-sizing', 'content'))) {
        var resize = function (textarea) {
            textarea.style.height = '';
            textarea.style.height = textarea.scrollHeight + 'px';
        };
        all('textarea.materialize-textarea').forEach(resize);
        document.addEventListener('input', function (event) {
            if (event.target.matches('textarea.materialize-textarea')) {
                resize(event.target);
            }
        });
    }

    // File fields: the chosen file's name shows in the text field next to the button
    document.addEventListener('change', function (event) {
        var field = event.target.closest('.file-field');
        var path = field && field.querySelector('input.file-path');
        if (path && event.target.type === 'file') {
            path.value = Array.prototype.map.call(event.target.files, function (file) {
                return file.name;
            }).join(', ');
            updateLabel(path, false);
        }
    });

    // The lock of a soirée's sign-ups (admin > Événements) shows what a click on it does
    all('.mdi.mdi-lock-open, .mdi.mdi-lock').forEach(function (icon) {
        function swap() {
            icon.classList.toggle('mdi-lock');
            icon.classList.toggle('mdi-lock-open');
        }

        icon.addEventListener('mouseenter', swap);
        icon.addEventListener('mouseleave', swap);
    });

    // Gallery cards and the message after an upload. Leave the address selectable if clipboard access is blocked.
    all('[data-clipboard-text]').forEach(function (button) {
        button.addEventListener('click', async function () {
            var url = button.dataset.clipboardText;
            try {
                await navigator.clipboard.writeText(url);
            } catch (error) {
                window.prompt('Copiez cette adresse', url);
            }
        });
    });

    // Event form: pasting the link of the Facebook post that announces the soirée puts its text in the description
    // (src/Events/FacebookPosts.php)
    var facebookPost = document.getElementById('facebook_post');
    var facebookStatus = document.getElementById('facebook_post-status');
    var description = document.getElementById('description');
    if (facebookPost && facebookStatus && description) {
        var lastLink = '';
        var fillFromFacebook = function () {
            var link = facebookPost.value.trim();
            if (link === '' || link === lastLink) {
                return;
            }
            lastLink = link;
            facebookStatus.textContent = 'Lecture du post sur Facebook…';
            fetch(facebookStatus.dataset.url + '?url=' + encodeURIComponent(link), {credentials: 'same-origin'})
                .then(function (response) {
                    return response.json();
                })
                .then(function (data) {
                    if (link !== facebookPost.value.trim()) {
                        return;
                    }
                    if (data.message) {
                        description.value = data.message;
                        description.dispatchEvent(new Event('input', {bubbles: true}));
                        description.dispatchEvent(new Event('change', {bubbles: true}));
                        facebookStatus.textContent = 'Description remplie avec le texte du post : relis-la avant d\'enregistrer.';
                    } else {
                        facebookStatus.textContent = data.error || 'Le post n\'a pas pu être lu.';
                    }
                })
                .catch(function () {
                    lastLink = '';
                    facebookStatus.textContent = 'Le post n\'a pas pu être lu : réessaie.';
                });
        };
        // On paste, and when a typed link is left: not at every key
        facebookPost.addEventListener('paste', function () {
            setTimeout(fillFromFacebook);
        });
        facebookPost.addEventListener('change', fillFromFacebook);
    }

    // Event form: when sign-ups open and close for the date and times picked, as App\Main\Calendar works it out from the
    // settings (data-window): opening that many days before at its time, not before the soirée before it is over;
    // closing at its time that many days before, or when the soirée starts, never after it ends. Every time is
    // Brussels' wall clock as text (Y-m-dTH:i), so they compare as strings whatever the admin's timezone
    var eventDate = document.getElementById('date');
    var registrationHint = document.getElementById('date-registration');
    if (eventDate && registrationHint) {
        var weekdays = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
        var months = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
        var ends = JSON.parse(registrationHint.dataset.ends || '{}');
        var registrationWindow = JSON.parse(registrationHint.dataset.window || '{}');
        var pad = function (number) {
            return (number < 10 ? '0' : '') + number;
        };
        // The day (Y-m-d) that many days before
        var daysBefore = function (day, days) {
            var date = new Date(Date.UTC(+day.slice(0, 4), day.slice(5, 7) - 1, day.slice(8, 10) - days));
            return date.getUTCFullYear() + '-' + pad(date.getUTCMonth() + 1) + '-' + pad(date.getUTCDate());
        };
        // "mercredi 4 novembre", "vendredi 6 novembre à 12h", as Calendar::dayTimeLabel() (Y-m-dTH:i)
        var dayLabel = function (moment) {
            var date = new Date(Date.UTC(+moment.slice(0, 4), moment.slice(5, 7) - 1, +moment.slice(8, 10)));
            var hours = moment.slice(11, 16).split(':');
            return weekdays[date.getUTCDay()] + ' ' + (date.getUTCDate() === 1 ? '1er' : date.getUTCDate()) + ' '
                + months[date.getUTCMonth()]
                + (moment.slice(11, 16) === '00:00' ? '' : ' à\u00a0' + parseInt(hours[0], 10) + 'h' + (hours[1] === '00' ? '' : hours[1]));
        };
        var timeOf = function (id) {
            var field = document.getElementById(id);
            return field && /^\d{2}:\d{2}/.test(field.value) ? field.value.slice(0, 5) : '';
        };
        var sayRegistration = function () {
            var day = eventDate.value;
            if (!/^\d{4}-\d{2}-\d{2}$/.test(day)) {
                return;
            }
            var opens = daysBefore(day, registrationWindow.days) + 'T' + registrationWindow.openTime;
            Object.keys(ends).forEach(function (soiree) {
                var end = ends[soiree].slice(0, 16);
                if (soiree < day && end > opens) {
                    opens = end;
                }
            });
            var start = day + 'T' + (timeOf('waltz_time') || timeOf('rock_time') || registrationWindow.startTime);
            var end = day + 'T' + registrationWindow.endTime;
            if (end <= start) {
                end = daysBefore(day, -1) + 'T' + registrationWindow.endTime;
            }
            var closes = daysBefore(day, registrationWindow.closeDays) + 'T'
                + (registrationWindow.closeTime || start.slice(11, 16));
            if (closes > end) {
                closes = end;
            }
            var until = closes === start ? 'jusqu’au début de la soirée' : 'jusqu’au ' + dayLabel(closes);
            var now = new Date().toLocaleString('sv-SE', {timeZone: 'Europe/Brussels'}).replace(' ', 'T').slice(0, 16);
            if (opens <= now) {
                registrationHint.textContent = 'Inscriptions sur le site dès l’enregistrement de l’événement, ' + until + '.';
                return;
            }
            registrationHint.textContent = 'Inscriptions sur le site dès le ' + dayLabel(opens) + ', ' + until + '.';
        };
        ['date', 'waltz_time', 'rock_time'].forEach(function (id) {
            var field = document.getElementById(id);
            if (field) {
                field.addEventListener('change', sayRegistration);
            }
        });
    }

    if (typeof tinymce !== 'undefined') tinymce.init({
        selector: '.tinymce',
        // The open source edition of TinyMCE, loaded from jsDelivr: no Tiny Cloud account or API key
        license_key: 'gpl',
        // The admin's dark mode, from the theme in place when the page opened
        skin: document.documentElement.getAttribute('data-theme') === 'dark' ? 'oxide-dark' : 'oxide',
        content_css: document.documentElement.getAttribute('data-theme') === 'dark' ? ['/css/base.css', 'dark'] : '/css/base.css',
        language: 'fr_FR',
        language_url: document.getElementById('tinymce-script').dataset.languageUrl,
        branding: false,
        promotion: false,
        plugins: 'image link table lists code',
        menu: {
            edit: {title: 'Modifier', items: 'undo redo | cut copy paste pastetext | selectall'},
            format: {title: 'Format', items: 'bold italic underline strikethrough superscript subscript | styles | removeformat'},
            table: {title: 'Table', items: 'inserttable tableprops deletetable | cell row column'},
            tools: {title: 'Tools', items: 'code'}
        },
        toolbar: 'undo redo | styles bold italic forecolor numlist | alignleft aligncenter alignright | link imageUploader image code',
        height: 300,
        setup: function (editor) {
            // The editing area is named after the field's label, else the title of the dialog it's in
            editor.on('init', function () {
                var textarea = editor.getElement();
                var label = document.querySelector('label[for="' + textarea.id + '"]');
                var dialog = textarea.closest('dialog');
                var heading = dialog && dialog.querySelector('h1, h2, h3, h4, h5, h6');
                var name = (label && label.textContent.trim()) || (heading && heading.textContent.trim());
                if (name) {
                    editor.getBody().setAttribute('aria-label', name);
                    editor.getContentAreaContainer().querySelector('iframe').title = name;
                }
            });
            editor.ui.registry.addButton('imageUploader', {
                icon: 'upload',
                tooltip: "Télécharger une image sur le serveur",
                onAction: function () {
                    window.open("/admin/about/gallery", "", "width=500,height=400");
                }
            });
        },
        image_dimensions: true,
        image_class_list: [
            {title: 'Aucune', value: ''},
            {title: 'Responsive', value: 'responsive-img'}
        ]
    });
})();
