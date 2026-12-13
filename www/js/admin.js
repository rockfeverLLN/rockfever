// Admin-only scripts (loaded by src/Admin/views/layout.twig and views/galleryLayout.twig).
(() => {
    const qsa = (selector, root = document) => root.querySelectorAll(selector);

    // Admin dark mode (admin-dark.css): defaults to the system preference (<meta name="color-scheme" content="light dark">).
    // Toggling to the opposite of the OS stores an explicit override; toggling back removes it to follow OS changes again.
    const darkMedia = window.matchMedia?.('(prefers-color-scheme: dark)');
    const systemTheme = () => (darkMedia?.matches ? 'dark' : 'light');
    const storedTheme = () => {
        try {
            const v = localStorage.getItem('admin-theme');
            return v === 'dark' || v === 'light' ? v : null;
        } catch {
            return null;
        }
    };

    function applyAdminTheme(override, notify) {
        const resolved = override || systemTheme();
        document.documentElement.setAttribute('data-theme', resolved);
        const scheme = document.querySelector('meta[name="color-scheme"]');
        if (scheme) scheme.content = override || 'light dark';
        const dark = resolved === 'dark';
        qsa('.theme-toggle[aria-pressed]').forEach((btn) => btn.setAttribute('aria-pressed', String(dark)));
        if (notify) document.dispatchEvent(new CustomEvent('admin-theme', {detail: resolved}));
    }

    if (document.body.classList.contains('admin')) {
        applyAdminTheme(storedTheme(), false);
        qsa('.theme-toggle').forEach((btn) => {
            btn.addEventListener('click', () => {
                const target = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
                const override = target === systemTheme() ? null : target;
                try {
                    if (override) {
                        localStorage.setItem('admin-theme', override);
                    } else {
                        localStorage.removeItem('admin-theme');
                    }
                } catch {}
                applyAdminTheme(override, true);
            });
        });
        darkMedia?.addEventListener?.('change', () => !storedTheme() && applyAdminTheme(null, true));
        addEventListener('storage', (e) => e.key === 'admin-theme' && applyAdminTheme(storedTheme(), true));
    }

    // Tooltips (data-tooltip): promoted to the top layer via popover="hint" and positioned by CSS Anchor Positioning.
    // Hoverable and Escape-dismissible (WCAG 1.4.13); linked via aria-describedby when adding new information.
    let tooltip = null;
    let tooltipHideTimer = null;
    let tooltipTrigger = null;

    const cancelTooltipHide = () => clearTimeout(tooltipHideTimer);
    const scheduleTooltipHide = () => {
        cancelTooltipHide();
        tooltipHideTimer = setTimeout(hideTooltip, 120);
    };

    function showTooltip(el) {
        if (!el.dataset.tooltip) return;
        cancelTooltipHide();
        if (!tooltip) {
            tooltip = document.createElement('div');
            tooltip.id = 'site-tooltip';
            tooltip.className = 'material-tooltip';
            tooltip.setAttribute('role', 'tooltip');
            tooltip.setAttribute('popover', 'hint');
            if (tooltip.popover !== 'hint') tooltip.setAttribute('popover', 'manual');
            tooltip.appendChild(Object.assign(document.createElement('div'), {className: 'tooltip-content'}));
            tooltip.addEventListener('mouseenter', cancelTooltipHide);
            tooltip.addEventListener('mouseleave', scheduleTooltipHide);
            document.body.appendChild(tooltip);
        }
        if (tooltipTrigger && tooltipTrigger !== el) {
            tooltipTrigger.style.anchorName = '';
            if (tooltipTrigger.dataset.tooltipDescribedby) {
                tooltipTrigger.removeAttribute('aria-describedby');
                delete tooltipTrigger.dataset.tooltipDescribedby;
            }
        }
        tooltipTrigger = el;
        el.style.anchorName = '--site-tooltip-anchor';
        tooltip.dataset.position = el.dataset.position || 'top';

        const content = tooltip.firstChild;
        content.textContent = '';
        el.dataset.tooltip.split(/<br\s*\/?>/i).forEach((line, i) => {
            if (i > 0) content.appendChild(document.createElement('br'));
            content.appendChild(document.createTextNode(line));
        });

        const norm = (s) => (s || '').replace(/\s+/g, ' ').trim().toLowerCase();
        if (!el.hasAttribute('aria-describedby') && norm(content.textContent) && norm(content.textContent) !== norm(el.getAttribute('aria-label') || el.textContent)) {
            el.setAttribute('aria-describedby', tooltip.id);
            el.dataset.tooltipDescribedby = '1';
        }
        try { if (!tooltip.matches(':popover-open')) tooltip.showPopover(); } catch {}
    }

    function hideTooltip() {
        cancelTooltipHide();
        if (tooltipTrigger) {
            tooltipTrigger.style.anchorName = '';
            if (tooltipTrigger.dataset.tooltipDescribedby) {
                tooltipTrigger.removeAttribute('aria-describedby');
                delete tooltipTrigger.dataset.tooltipDescribedby;
            }
            tooltipTrigger = null;
        }
        if (tooltip?.matches(':popover-open')) {
            try { tooltip.hidePopover(); } catch {}
        }
    }

    qsa('.tooltipped[data-tooltip]').forEach((el) => {
        el.addEventListener('mouseenter', () => showTooltip(el));
        el.addEventListener('focus', () => showTooltip(el));
        el.addEventListener('mouseleave', scheduleTooltipHide);
        el.addEventListener('blur', hideTooltip);
    });
    document.addEventListener('keydown', (e) => e.key === 'Escape' && hideTooltip());

    // Delete/action confirmation (<form data-confirm="question">) — also handles .name-pairs-sure.
    // Not an onsubmit attribute, which ContentSecurityPolicyMiddleware blocks.
    document.addEventListener('submit', (e) => {
        const question = e.target.dataset?.confirm;
        if (question && !confirm(question)) e.preventDefault();
    });

    // /admin/statistics/names: an answer is saved at once and its row leaves the list
    const namePairs = document.getElementById('name-pairs');
    if (namePairs) {
        const pairsLeft = document.getElementById('name-pairs-left');
        namePairs.addEventListener('submit', async (e) => {
            const form = e.target;
            e.preventDefault();
            form.classList.add('saving');
            try {
                const res = await fetch(form.action, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {'X-Requested-With': 'fetch'},
                    body: new URLSearchParams(new FormData(form, e.submitter))
                });
                const next = form.nextElementSibling;
                if (res.status !== 204 || !namePairs.querySelector('.name-pair:not(.saving)')) {
                    location.reload();
                    return;
                }
                form.remove();
                pairsLeft.textContent = Number(pairsLeft.textContent) - 1;
                next?.querySelector('button')?.focus();
            } catch {
                location.reload();
            }
        });
    }

    // Gallery cards and upload notice: copy URL to clipboard, falling back to prompt if blocked
    qsa('[data-clipboard-text]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const url = btn.dataset.clipboardText;
            try { await navigator.clipboard.writeText(url); } catch { prompt('Copiez cette adresse', url); }
        });
    });

    // Event form: pasting a Facebook post link fills the description with its text (src/Events/FacebookPosts.php)
    const facebookPost = document.getElementById('facebook_post');
    const facebookStatus = document.getElementById('facebook_post-status');
    const description = document.getElementById('description');
    if (facebookPost && facebookStatus && description) {
        let lastLink = '';
        const fillFromFacebook = async () => {
            const link = facebookPost.value.trim();
            if (!link || link === lastLink) return;
            lastLink = link;
            facebookStatus.textContent = 'Lecture du post sur Facebook…';
            try {
                const res = await fetch(`${facebookStatus.dataset.url}?url=${encodeURIComponent(link)}`, {credentials: 'same-origin'});
                const data = await res.json();
                if (link !== facebookPost.value.trim()) return;
                if (data.message) {
                    description.value = data.message;
                    description.dispatchEvent(new Event('input', {bubbles: true}));
                    description.dispatchEvent(new Event('change', {bubbles: true}));
                    facebookStatus.textContent = "Description remplie avec le texte du post : relis-la avant d'enregistrer.";
                } else {
                    facebookStatus.textContent = data.error || "Le post n'a pas pu être lu.";
                }
            } catch {
                lastLink = '';
                facebookStatus.textContent = "Le post n'a pas pu être lu : réessaie.";
            }
        };
        facebookPost.addEventListener('paste', () => setTimeout(fillFromFacebook));
        facebookPost.addEventListener('change', fillFromFacebook);
    }

    // Event form: live registration open/close window preview (Brussels wall clock, matching App\Main\Calendar)
    const eventDate = document.getElementById('date');
    const registrationHint = document.getElementById('date-registration');
    if (eventDate && registrationHint) {
        const ends = JSON.parse(registrationHint.dataset.ends || '{}');
        const win = JSON.parse(registrationHint.dataset.window || '{}');
        const dateFmt = new Intl.DateTimeFormat('fr-FR', {weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC'});
        const daysBefore = (day, days) => {
            const d = new Date(Date.UTC(+day.slice(0, 4), +day.slice(5, 7) - 1, +day.slice(8, 10) - days));
            return d.toISOString().slice(0, 10);
        };
        const dayLabel = (moment) => {
            const d = new Date(Date.UTC(+moment.slice(0, 4), +moment.slice(5, 7) - 1, +moment.slice(8, 10)));
            const dateStr = dateFmt.format(d).replace(/\b1 /, '1er ');
            const time = moment.slice(11, 16);
            if (time === '00:00') return dateStr;
            const [h, m] = time.split(':');
            return `${dateStr} à\u00a0${parseInt(h, 10)}h${m === '00' ? '' : m}`;
        };
        const timeOf = (id) => {
            const v = document.getElementById(id)?.value || '';
            return /^\d{2}:\d{2}/.test(v) ? v.slice(0, 5) : '';
        };
        const sayRegistration = () => {
            const day = eventDate.value;
            if (!/^\d{4}-\d{2}-\d{2}$/.test(day)) return;
            let opens = `${daysBefore(day, win.days)}T${win.openTime}`;
            for (const [soiree, rawEnd] of Object.entries(ends)) {
                const end = rawEnd.slice(0, 16);
                if (soiree < day && end > opens) opens = end;
            }
            const start = `${day}T${timeOf('waltz_time') || timeOf('rock_time') || win.startTime}`;
            let end = `${day}T${win.endTime}`;
            if (end <= start) end = `${daysBefore(day, -1)}T${win.endTime}`;
            let closes = `${daysBefore(day, win.closeDays)}T${win.closeTime || start.slice(11, 16)}`;
            if (closes > end) closes = end;
            const until = closes === start ? 'jusqu’au début de la soirée' : `jusqu’au ${dayLabel(closes)}`;
            const now = new Date().toLocaleString('sv-SE', {timeZone: 'Europe/Brussels'}).replace(' ', 'T').slice(0, 16);
            registrationHint.textContent = opens <= now
                ? `Inscriptions sur le site dès l’enregistrement de l’événement, ${until}.`
                : `Inscriptions sur le site dès le ${dayLabel(opens)}, ${until}.`;
        };
        ['date', 'waltz_time', 'rock_time'].forEach((id) => document.getElementById(id)?.addEventListener('change', sayRegistration));
    }

    // TinyMCE init (open-source GPL edition from jsDelivr)
    if (typeof tinymce !== 'undefined') {
        const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        tinymce.init({
            selector: '.tinymce',
            license_key: 'gpl',
            skin: isDark ? 'oxide-dark' : 'oxide',
            content_css: isDark ? ['/css/base.css', 'dark'] : '/css/base.css',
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
            setup(editor) {
                editor.on('init', () => {
                    const textarea = editor.getElement();
                    const label = document.querySelector(`label[for="${textarea.id}"]`);
                    const heading = textarea.closest('dialog')?.querySelector('h1, h2, h3, h4, h5, h6');
                    const name = label?.textContent.trim() || heading?.textContent.trim();
                    if (name) {
                        editor.getBody().setAttribute('aria-label', name);
                        editor.getContentAreaContainer().querySelector('iframe').title = name;
                    }
                });
                editor.ui.registry.addButton('imageUploader', {
                    icon: 'upload',
                    tooltip: 'Télécharger une image sur le serveur',
                    onAction: () => open('/admin/about/gallery', '', 'width=500,height=400')
                });
            },
            image_dimensions: true,
            image_class_list: [
                {title: 'Aucune', value: ''},
                {title: 'Responsive', value: 'responsive-img'}
            ]
        });
    }
})();
