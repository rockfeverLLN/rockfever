// Opens the pages that use JavaScript in headless Chrome and fails if a script throws, logs an error, doesn't
// load, or if a widget doesn't work. bin/smoke-test.sh only checks the HTML answers, this checks that the site's
// own widgets (www/js/script.js, admin.js, guests.js) and TinyMCE and Chart.js still work after an update.
// Used by bin/test.sh on every pull request, with no npm packages: Node talks to Chrome over its
// DevTools protocol.
//
// Expects a database filled by `composer migrate && composer seed` (the admin login comes from RolesSeeder).
// Usage: node bin/browser-test.mjs [base-url]   (default http://127.0.0.1:8000; Node 20 needs --experimental-websocket)
//        CHROME=/path/to/chrome to use another browser than Google Chrome
import {spawn} from 'node:child_process';
import {mkdtempSync, rmSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join} from 'node:path';

const BASE = process.argv[2] || 'http://127.0.0.1:8000';

// path: what must be true once the page's scripts ran. The checks run again until they pass, so the ones that click
// only do it while the widget isn't open yet
const PAGES = [
    // Side menu: the menu button opens the native modal <dialog class="sidenav"> via commandfor/command
    ['/', "(document.querySelector('dialog.sidenav[open]') || document.querySelector('.sidenav-trigger').click(),"
        + " !!document.querySelector('dialog.sidenav[open]') && document.querySelector('dialog.sidenav').matches(':modal'))"],
    // A text field's label moves up once it's filled (pure CSS via :not(:placeholder-shown))
    ['/contact', "(() => { const input = document.querySelector('.input-field input');"
        + " const label = input.parentElement.querySelector('label');"
        + " if (!input.value) input.value = 'Test';"
        + " return input.matches(':not(:placeholder-shown)') && getComputedStyle(label).transform !== 'matrix(1, 0, 0, 1, 0, 12)'; })()"],
    // The role is a native select, shown, and the mobile drawer is a native <dialog>
    ['/login', "!!document.querySelector('dialog.sidenav') && document.querySelector('select[name=role]').offsetHeight > 0"],
    // Collapsible (<details name="...">: opening another soirée closes the first), native popover dropdown, and anchored tooltip.
    // On the past events: the test database's are all past, and /admin/events only lists those to come (their buttons hold the tooltips)
    ['/admin/events/past', "(() => {"
        + " const items = document.querySelectorAll('.collapsible > details');"
        + " if (!items[1].open) {"
        + "  items[0].querySelector('summary').click(); items[1].querySelector('summary').click(); }"
        + " const menu = document.getElementById('params-dropdown');"
        + " if (!menu.matches(':popover-open')) document.querySelector('.dropdown-trigger').click();"
        + " document.querySelector('.tooltipped').dispatchEvent(new MouseEvent('mouseenter'));"
        + " const tip = document.querySelector('.material-tooltip:popover-open');"
        + " return items[1].open && !items[0].open"
        + "  && !!tip && tip.textContent.length > 0"
        + "  && menu.matches(':popover-open') && menu.parentElement.tagName === 'LI'; })()"],
    // The browser's date and time pickers, with the event's values
    ['/admin/events/1', "/^\\d{4}-\\d{2}-\\d{2}$/.test(document.querySelector('input[type=date][name=date]').value)"
        + " && /^\\d{2}:\\d{2}$/.test(document.querySelector('input[type=time][name=waltz_time]').value)"],
    // A new event says when its sign-ups open, again when its date changes (7 days before by default)
    ['/admin/events/new', "(() => { const date = document.getElementById('date');"
        + " date.value = '2030-01-16'; date.dispatchEvent(new Event('change'));"
        + " return document.getElementById('date-registration').textContent.includes('dès le mercredi 9 janvier'); })()"],
    // The list and the numbers load, and the search filters the list
    ['/admin/events/list/1', "(() => {"
        + " const items = document.querySelectorAll('#guests-list .collection-item');"
        + " const search = document.getElementById('guest-search');"
        + " search.value = 'zzzz'; search.dispatchEvent(new Event('input'));"
        + " const hidden = [...items].every(item => item.style.display === 'none');"
        + " search.value = ''; search.dispatchEvent(new Event('input'));"
        + " return items.length > 0 && hidden && !!items[0].querySelector('[data-remove]')"
        + " && document.getElementById('attendees').textContent !== '-'; })()"],
    // The dashboard's chart of the last soirées
    ['/admin', "!!Chart.getChart('dancersChart') && Chart.getChart('dancersChart').getDatasetMeta(0).data.length > 0"],
    // Card reveal (native popover), and the arrivals chart drew its lines
    ['/admin/events/statistics/1', "(document.querySelector('.card-reveal:popover-open') || document.querySelector('.activator').click(),"
        + " !!document.querySelector('.card-reveal:popover-open'))"
        + " && Chart.getChart('myChart').getDatasetMeta(1).data.length > 0"],
    // The tables hidden for screen readers add nothing to the page's height: a table on its own ignores .sr-only's
    ['/admin/statistics', "['eventsChart', 'loyaltyChart'].every(id => Chart.getChart(id).getDatasetMeta(0).data.length > 0)"
        + " && [...document.querySelectorAll('.sr-only')].every(element => element.offsetHeight <= 1)"
        + " && document.documentElement.scrollHeight <= Math.ceil(document.querySelector('main').getBoundingClientRect().bottom + scrollY)"],
    ['/admin/about/1', "tinymce.get().length > 0 && tinymce.get()[0].initialized"
        + " && !!tinymce.get()[0].ui.registry.getAll().buttons.imageuploader"],
    // The settings page: TinyMCE on the R.O.I. and the conditions
    ['/admin/values', "tinymce.get().length === 2 && tinymce.get().every(e => e.initialized)"],
    // Check both columns and the address passed to the clipboard without changing the system clipboard.
    ['/admin/about/gallery', "(() => {"
        + " const gallery = document.querySelector('.about-gallery');"
        + " const card = gallery.querySelector('.card');"
        + " let copied; navigator.clipboard.writeText = async text => { copied = text; };"
        + " card.querySelector('button').click();"
        + " return copied === card.querySelector('input').value && getComputedStyle(gallery).columnCount === '2'"
        + " && getComputedStyle(card).breakInside === 'avoid'; })()"],
    // In Instagram's browser, a calendar link that can't leave for the real browser ends on the help popup. The third
    // value is the browser the page is opened as
    ['/calendrier', "(window.tapped || (window.tapped = true, document.querySelector('.calendar-subscribe a').click()),"
        + " document.getElementById('inAppBrowser').open)",
        'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 Instagram 350.0.0.0'],
];
// Chrome has no handler for Safari's scheme
const IGNORED = /Failed to launch 'x-safari-/;

const chromePath = process.env.CHROME || (process.platform === 'darwin'
    ? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' : 'google-chrome');
const profile = mkdtempSync(join(tmpdir(), 'chrome-'));
const chrome = spawn(chromePath, [
    '--headless=new', '--remote-debugging-port=0', `--user-data-dir=${profile}`, '--no-first-run',
    '--no-default-browser-check', '--no-sandbox', 'about:blank',
], {stdio: ['ignore', 'ignore', 'pipe']});
const browserUrl = await new Promise((resolve, reject) => {
    let output = '';
    chrome.stderr.on('data', chunk => {
        output += chunk;
        const match = output.match(/DevTools listening on (ws:\/\/\S+)/);
        if (match) resolve(match[1]);
    });
    chrome.on('exit', () => reject(new Error(`Chrome didn't start:\n${output}`)));
});

// Connects to the page Chrome opened at start
const targets = await (await fetch(browserUrl.replace(/^ws:\/\/([^/]+).*/, 'http://$1/json/list'))).json();
const socket = new WebSocket(targets.find(t => t.type === 'page').webSocketDebuggerUrl);
await new Promise(resolve => socket.addEventListener('open', resolve));
let nextId = 0;
const pending = new Map();
let problems = [];
socket.addEventListener('message', ({data}) => {
    const message = JSON.parse(data);
    if (message.id !== undefined) {
        const {resolve, reject} = pending.get(message.id);
        pending.delete(message.id);
        message.error ? reject(new Error(message.error.message)) : resolve(message.result);
        return;
    }
    const p = message.params;
    if (message.method === 'Runtime.exceptionThrown') {
        problems.push(p.exceptionDetails.exception?.description || p.exceptionDetails.text);
    } else if (message.method === 'Runtime.consoleAPICalled' && p.type === 'error') {
        problems.push('console.error: ' + p.args.map(a => a.value ?? a.description).join(' '));
    } else if (message.method === 'Log.entryAdded' && p.entry.level === 'error' && !IGNORED.test(`${p.entry.text} ${p.entry.url || ''}`)) {
        problems.push(`${p.entry.text} ${p.entry.url || ''}`);
    }
});
const send = (method, params = {}) => new Promise((resolve, reject) => {
    const id = nextId++;
    pending.set(id, {resolve, reject});
    socket.send(JSON.stringify({id, method, params}));
});
const evaluate = async expression => {
    const {result, exceptionDetails} = await send('Runtime.evaluate', {expression, awaitPromise: true, returnByValue: true});
    if (exceptionDetails) throw new Error(exceptionDetails.exception?.description || exceptionDetails.text);
    return result.value;
};
const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));

await send('Runtime.enable');
await send('Log.enable');
await send('Page.enable');

let failed = false;
try {
    // Same login as bin/smoke-test.sh, from the test database's RolesSeeder
    await send('Page.navigate', {url: `${BASE}/login`});
    await sleep(500);
    await evaluate(`fetch('/login', {method: 'POST', body: new URLSearchParams({role: 'administrator', password: 'admin'})})
        .then(r => r.ok)`);

    const defaultAgent = await evaluate('navigator.userAgent');
    for (const [path, check, userAgent] of PAGES) {
        problems = [];
        await send('Emulation.setUserAgentOverride', {userAgent: userAgent || defaultAgent});
        await send('Page.navigate', {url: BASE + path});
        // The site's scripts load after the first paint (views/layout.twig), and TinyMCE loads its parts after
        // that: wait until the check passes, for up to 15 seconds
        let ok = false, error = '';
        for (let waited = 0; waited < 15000 && !ok; waited += 250) {
            await sleep(250);
            try {
                ok = await evaluate(`document.readyState === 'complete' && !!(${check})`);
            } catch (e) {
                error = e.message.split('\n')[0];
            }
        }
        await sleep(500);
        // Fanboy's Social and Annoyance lists hide these classes, including on ordinary profile links.
        if (ok && path === '/') {
            const profilesVisible = await evaluate(`(() => {
                const filters = new CSSStyleSheet();
                filters.replaceSync('.footer-social, .mdi-facebook { display: none !important; }');
                document.adoptedStyleSheets.push(filters);
                const visible = ['footer h2', 'footer a[title="Facebook"] i', 'footer a[title="Instagram"] i']
                    .every(selector => document.querySelector(selector)?.getBoundingClientRect().width > 0);
                document.adoptedStyleSheets.pop();
                return visible;
            })()`);
            if (!profilesVisible) problems.push('Content filters hide the footer heading or profile icons');
        }
        // The public page follows a device theme change without a reload. Its canvas stays navy
        // behind the footer in both modes, including when the mobile browser shows the overscroll area.
        if (ok && path === '/') {
            for (const scheme of ['dark', 'light']) {
                await send('Emulation.setEmulatedMedia', {features: [{name: 'prefers-color-scheme', value: scheme}]});
                const [canvas, footer, body, main] = await evaluate(`['html', '.footer-copyright', 'body', 'main'].map(
                    selector => getComputedStyle(document.querySelector(selector)).backgroundColor)`);
                if (canvas !== footer || canvas !== 'rgb(2, 37, 73)' ||
                    (scheme === 'light' && body !== footer) ||
                    main !== (scheme === 'dark' ? 'rgb(12, 24, 38)' : 'rgb(255, 255, 255)')) {
                    problems.push(`Unexpected ${scheme} backgrounds: ${canvas}, ${footer}, ${body}, ${main}`);
                }
            }
            await send('Emulation.setEmulatedMedia', {features: []});
        }
        if (ok && problems.length === 0) {
            console.log(`  ok   ${path}`);
        } else {
            failed = true;
            console.log(`  FAIL ${path}${ok ? '' : `: ${check} never became true${error ? ` (${error})` : ''}`}`);
            problems.forEach(problem => console.log(`       ${problem}`));
        }
    }
} finally {
    socket.close();
    if (chrome.exitCode === null) {
        const exited = new Promise(resolve => chrome.on('exit', resolve));
        chrome.kill();
        await exited;
    }
    // Chrome's helper processes can still be writing to the profile for a moment: the test result doesn't depend on it
    try {
        rmSync(profile, {recursive: true, force: true, maxRetries: 10, retryDelay: 200});
    } catch (e) {
        console.log(`  (couldn't remove ${profile}: ${e.code})`);
    }
}
process.exit(failed ? 1 : 0);
