// Drives Chromium through a fresh installation and saves the guide's screenshots
// as PNG (tests/handbook-screenshots.py sets it up and converts them to WebP).
// Frames mark where to click; the guide's text never relies on their colour.
const { chromium } = require('playwright');
const path = require('path');
const fs = require('node:fs');

const base = process.env.HANDBOOK_URL;
const lang = process.env.HANDBOOK_LANG || 'de';
const password = process.env.HANDBOOK_PASSWORD;
const out = process.env.HANDBOOK_SHOTS;
const only = process.env.HANDBOOK_ONLY || '';
const other = lang === 'de' ? 'en' : 'de';
const FRAME = '#ef9524'; // Pop's notice colour

const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));

async function setup(request) {
    const form = await (await request.get(base + '/admin/setup.php')).text();
    const token = (form.match(/name="csrf_token" value="([^"]+)"/) || [])[1];
    if (!token) throw Error('Setup form without CSRF token');
    const body = new URLSearchParams();
    body.append('csrf_token', token);
    body.append('site_name', 'nibbly Demo');
    body.append('languages[]', lang);
    body.append('languages[]', other);
    body.append('primary_lang', lang);
    body.append('username', 'admin');
    body.append('email', 'admin@example.test');
    body.append('password', password);
    body.append('password_confirm', password);
    const response = await request.post(base + '/admin/setup.php', {
        data: body.toString(),
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' }
    });
    if (!response.ok()) throw Error('Setup failed: ' + response.status());
}

// Neutral directory and repeatable-card examples, written only to the disposable fixture.
function seedDirectoryExamples() {
    const root = process.env.HANDBOOK_ROOT;
    if (!root || !path.basename(root).startsWith('nibbly-handbook-')) throw Error('Expected disposable handbook fixture');
    const write = (file, data) => fs.writeFileSync(path.join(root, file), JSON.stringify(data));
    write('content/news-tags.json', {tags: lang === 'de'
        ? {garten:'Garten', gartenfest:'Gartenfest', sommer:'Sommer'}
        : {garden:'Garden', 'garden-party':'Garden party', summer:'Summer'}});
    // A second, disposable account makes all user actions visible in the guide.
    const users=JSON.parse(fs.readFileSync(path.join(root,'content/users.json'),'utf8'));
    if(!users.users.some(user=>user.id==='handbook-editor')) {
        users.users.push({...users.users[0],id:'handbook-editor',username:lang==='de'?'redaktion':'editor',
            email:'editor@example.test',role:'editor',lastLogin:null,resetToken:null,resetTokenExpiry:null});
        write('content/users.json',users);
    }
    write('content/content-types.json', {section:{label:{de:'Rubrikseite',en:'Section page'},fieldLabels:{featured:{de:'Empfohlene Inhalte',en:'Recommended content'}}}});
    for (const language of [lang,other]) {
        const de=language==='de', prefix=language+'_';
        const names=de?['Erste Schritte','Checkliste','Downloads']:['Getting started','Checklist','Downloads'];
        const slugs=['getting-started','checklist','downloads'];
        const page=(slug,title,extra)=>write('content/pages/'+prefix+slug.replaceAll('/','__')+'.json',{
            page:prefix+slug.replaceAll('/','__'),lang:language,title,path:slug,siteId:prefix+slug,
            contentType:'page',description:de?'Praktische Informationen für die tägliche Arbeit mit deiner Website.':'Practical information for everyday work on your website.',
            nav:slug==='guides'?['header']:[],sections:[],...extra});
        page('guides',de?'Wissen':'Guides',{contentType:'section',structure:{parent:null,order:1,shortcut:true},
            sections:[{id:'intro',type:'text',content:de?'<p>Hier findest du Anleitungen und praktische Hilfen.</p>':'<p>Find guides and practical resources here.</p>'}],
            featured:slugs.map((slug,i)=>({reference:{type:'content-reference',kind:'page',categories:['section:'+prefix+'guides'],target:'page:'+prefix+'guides/'+slug,label:names[i]}}))});
        slugs.forEach((slug,i)=>page('guides/'+slug,names[i],{structure:{parent:prefix+'guides',order:i},image:'/assets/images/starter/news-getting-started.webp',imageAlt:de?'Helle Papierformen mit weichen Schatten.':'Light paper shapes with soft shadows.',
            sections:[{id:'intro',type:'text',title:de?'Gut vorbereitet starten':'Prepare for a good start',content:de?'<p>Mach dich zuerst mit der Seitenverwaltung vertraut. Wähle eine Seite aus und öffne sie zum Bearbeiten.</p>':'<p>Start by exploring the page directory. Select a page and open it for editing.</p>'},
            {id:'more',type:'text',title:de?'Schritt für Schritt':'Step by step',content:de?'<p>Texte, Bilder und Abschnitte lassen sich in beiden Editoren bearbeiten. Speichere deine Änderungen, wenn du fertig bist.</p>':'<p>Edit texts, images and sections in either editor. Save your changes when you are ready.</p>'}]}));
        page('linked-content',de?'Inhalte empfehlen':'Recommended reading',{sections:[{id:'reference',type:'content-reference',reference:{type:'content-reference',kind:'page',categories:['section:'+prefix+'guides'],target:'page:'+prefix+'guides/getting-started'}}]});
    }
}

/** Frames around elements (selectors or locators), drawn above everything. */
async function mark(page, targets, padding = 4) {
    const boxes = [];
    for (const target of targets) {
        const locator = typeof target === 'string' ? page.locator(target).first() : target;
        if (!(await locator.count())) throw Error('Nothing to mark: ' + target);
        const box = await locator.boundingBox();
        if (box) boxes.push(box);
    }
    await page.evaluate(({ boxes, padding, colour }) => {
        for (const box of boxes) {
            // Inside the viewport, so a frame at the edge stays whole
            const left = Math.max(3, box.x - padding);
            const top = Math.max(3, box.y - padding);
            const right = Math.min(innerWidth - 3, box.x + box.width + padding);
            const bottom = Math.min(innerHeight - 3, box.y + box.height + padding);
            const frame = document.createElement('div');
            frame.className = 'hb-shot-frame';
            Object.assign(frame.style, {
                position: 'fixed', zIndex: 2147483647, pointerEvents: 'none', boxSizing: 'border-box',
                left: left + 'px', top: top + 'px', width: (right - left) + 'px', height: (bottom - top) + 'px',
                border: '3px solid ' + colour, borderRadius: '8px',
                boxShadow: '0 0 0 3px rgba(255,255,255,.55)'
            });
            document.body.appendChild(frame);
        }
    }, { boxes, padding, colour: FRAME });
}

async function unmark(page) {
    await page.evaluate(() => document.querySelectorAll('.hb-shot-frame').forEach(frame => frame.remove()));
}

/** Top part of the viewport, for shots about the admin bar: larger in the guide's column. */
const TOP = height => ({ x: 0, y: 0, width: 1440, height });

/** An element's box with a margin, for shots of a single dialog. */
async function around(page, selector, margin = 24) {
    const box = await (typeof selector === 'string' ? page.locator(selector).first() : selector).boundingBox();
    const x = Math.max(0, box.x - margin);
    const y = Math.max(0, box.y - margin);
    const viewport=page.viewportSize();
    return { x, y, width: Math.min(viewport.width - x, box.width + margin * 2), height: Math.min(viewport.height - y, box.height + margin * 2) };
}

async function shot(page, name, targets = [], clip = undefined) {
    // Toasts come and go with timing; they are not part of any explanation
    await page.addStyleTag({ content: '.editor-toast, .toast { display: none !important; }' });
    if (targets.length) await mark(page, targets);
    await page.screenshot({ path: path.join(out, name + '.png'), animations: 'disabled', clip });
    await unmark(page);
    console.log('  ' + name);
}

async function login(page) {
    await page.goto(base + '/admin/index.php');
    await page.locator('#username').fill('admin');
    await page.locator('#password').fill(password);
    await Promise.all([
        page.waitForURL('**/admin/dashboard.php**'),
        page.locator('form').first().locator('button[type=submit]').click()
    ]);
    await page.waitForLoadState('networkidle');
}

async function dashboard(page, hash, ready) {
    await page.goto(base + '/admin/dashboard.php#' + hash);
    await page.waitForLoadState('networkidle');
    if (ready) await page.locator(ready).first().waitFor({ state: 'visible', timeout: 10000 });
    await sleep(400);
}

async function frontend(page, url, edit) {
    await page.goto(base + url);
    await page.waitForLoadState('load');
    await page.locator('#admin-bar').waitFor();
    if (edit) {
        await page.locator('#admin-btn-edit:not([disabled])').click();
        await page.locator('body.edit-mode-active').waitFor();
        await sleep(400);
    }
}

// Every shot: name and how to get there. Names stay stable; chapters refer to them.
const SHOTS = [
    ['login', async ({ guest }) => {
        await guest.goto(base + '/admin/index.php');
        await guest.waitForLoadState('networkidle');
        await shot(guest, 'login', ['#username', '#password']);
    }],
    ['dashboard', async ({ page }) => {
        await dashboard(page, 'home', '.sidebar-nav');
        await shot(page, 'dashboard', ['.admin-sidebar .sidebar-nav', '.topbar-handbook']);
    }],
    ['adminbar', async ({ page }) => {
        await frontend(page, '/', false);
        await page.locator('#admin-btn-edit:not([disabled])').waitFor();
        await shot(page, 'adminbar', ['#admin-btn-edit', '.admin-bar-link--handbook'], TOP(420));
    }],
    ['edit-mode', async ({ page }) => {
        await frontend(page, '/', true);
        const text = page.locator('.editable-field-html').first();
        await text.scrollIntoViewIfNeeded();
        await text.hover();
        await sleep(300);
        await shot(page, 'edit-mode', ['#admin-btn-save', '#admin-btn-save-exit'], TOP(620));
    }],
    ['text-toolbar', async ({ page }) => {
        await frontend(page, '/', true);
        const text = page.locator('.editable-field-html').first();
        await text.scrollIntoViewIfNeeded();
        await text.click();
        await page.locator('.floating-toolbar').first().waitFor({ state: 'visible' });
        await sleep(300);
        const box = await text.boundingBox();
        await shot(page, 'text-toolbar', ['.floating-toolbar'], { x: 0, y: Math.max(0, box.y - 150), width: 1440, height: 340 });
    }],
    ['undo', async ({ page }) => {
        await frontend(page, '/', true);
        const title = page.locator('[data-field$=".text"].editable-field').first();
        await title.click();
        // Caret to the end of the heading, whatever the click selected
        await title.evaluate(element => {
            const range = document.createRange();
            range.selectNodeContents(element);
            range.collapse(false);
            const selection = getSelection();
            selection.removeAllRanges();
            selection.addRange(range);
        });
        await page.keyboard.type(lang === 'de' ? ' – neu' : ' – new');
        await page.locator('body').click({ position: { x: 20, y: 600 } });
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.mouse.move(1400, 880);
        await sleep(300);
        await shot(page, 'undo', ['#admin-btn-undo', '#admin-btn-cancel', '#admin-btn-save', '#admin-btn-save-exit'], TOP(420));
    }],
    ['sections', async ({ page }) => {
        await frontend(page, '/', true);
        const section = page.locator('.editable-section[data-section-type="image"]').first();
        await section.scrollIntoViewIfNeeded();
        await section.hover({ position: { x: 120, y: 120 } });
        await page.locator('.editable-section.is-overlay-active .overlay-btn').first().waitFor({ state: 'visible' });
        await sleep(300);
        await shot(page, 'sections', ['.editable-section.is-overlay-active .editable-overlay']);
    }],
    ['link-editor', async ({ page }) => {
        await frontend(page, '/components', true);
        const link = page.locator('a[data-editable-link]').first();
        await link.scrollIntoViewIfNeeded();
        await link.click();
        await sleep(800);
        await shot(page, 'link-editor', [], await around(page, '#link-editor-modal .editor-modal-content', 40));
    }],
    ['image-manager', async ({ page }) => {
        await frontend(page, '/', true);
        const image = page.locator('img[data-editable-image]').first();
        await image.scrollIntoViewIfNeeded();
        await image.click();
        await page.locator('#nb-imgmgr-modal.active').waitFor({ state: 'visible', timeout: 10000 });
        await sleep(800);
        await shot(page, 'image-manager', [], await around(page, '#nb-imgmgr-modal.active .nb-imgmgr-dialog', 24));
    }],
    ['pages', async ({ page }) => {
        await dashboard(page, 'content', '#pageDirectoryTree');
        await page.locator('[data-directory-branch="'+lang+'_guides"]').click();
        const toggle=page.locator('.nb-directory-branch').filter({has:page.locator('[data-directory-branch="'+lang+'_guides"]')}).locator('.nb-directory-toggle');
        if(await toggle.getAttribute('aria-expanded')==='false')await toggle.click();
        await sleep(300);
        await shot(page, 'pages', ['.nb-directory-trail','.nb-directory-search-limit'], TOP(750));
    }],
    ['page-editor', async ({ page }) => {
        await dashboard(page, 'page/' + lang + '_guides__getting-started', '.nb-directory-settings');
        await sleep(400);
        await shot(page, 'page-editor', ['.nb-directory-settings'] );
    }],
    ['content-reference', async ({ page }) => {
        await page.setViewportSize({width:1440,height:1150});
        await frontend(page, '/linked-content', true);
        const block=page.locator('.editable-section[data-section-type="content-reference"]');
        await block.hover();await block.locator('.overlay-btn-edit').click();
        await page.locator('#editor-modal .nb-reference select').first().waitFor();
        await page.locator('#editor-modal .nb-reference input[type=text]').first().fill(lang==='de'?'So gelingt der Einstieg':'Start with confidence');
        await page.locator('#editor-modal [data-reference-filter=pageType]').selectOption('page');
        await sleep(350);
        await shot(page, 'content-reference', [], await around(page, '#editor-modal .editor-modal-content'));
        await page.locator('#editor-modal .editor-close-btn').click();
        await page.setViewportSize({width:1440,height:900});
    }],
    ['sortable-list', async ({ page }) => {
        await dashboard(page, 'page/' + lang + '_guides', '[data-list-path="featured"]');
        const group=page.locator('[data-group-path="featured"]').first();
        const list=page.locator('[data-list-path="featured"]');
        if(!await list.isVisible())await group.locator(':scope > .ce-group-header').click();
        await group.scrollIntoViewIfNeeded();
        await sleep(350);
        await shot(page,'sortable-list',[list.locator('.ce-array-drag-handle').first()],await around(page,'[data-group-path="featured"]',24));
    }],
    ['media', async ({ page }) => {
        await dashboard(page, 'media', '#adminMain');
        await sleep(800);
        await shot(page, 'media');
    }],
    ['menus', async ({ page }) => {
        await dashboard(page, 'menus', '#mfMenus .mf-panel');
        await shot(page, 'menus');
    }],
    ['news', async ({ page }) => {
        await dashboard(page, 'news', '#adminMain');
        await sleep(600);
        await shot(page, 'news');
    }],
    ['post-tags', async ({ page }) => {
        await dashboard(page, 'news/new', '#newsTags');
        const input = page.locator('#newsTags');
        const field = page.locator('.editor-form-row').filter({has: input});
        await input.fill(lang === 'de' ? 'Sommer' : 'Summer');
        await input.press('Enter');
        await input.evaluate(el => el.scrollIntoView({block:'center', behavior:'instant'}));
        await input.fill('Gar');
        const first = page.getByRole('option', {name: lang === 'de' ? 'Garten' : 'Garden', exact: true});
        await first.waitFor();
        const clip = await around(page, field, 10);
        const options = await page.locator('#newsTagSuggestions').boundingBox();
        clip.height = options.y + options.height - clip.y;
        await shot(page, 'post-tags-suggest', [], clip);
        await first.click();
        await input.fill(lang === 'de' ? 'Blumen' : 'Flowers');
        await input.press('Enter');
        await input.blur();
        await shot(page, 'post-tags-selected', [], await around(page, field, 10));
        await page.reload();
    }],
    ['events', async ({ page }) => {
        await dashboard(page, 'events', '#adminMain');
        await sleep(600);
        await shot(page, 'events');
    }],
    ['people', async ({ page }) => {
        await dashboard(page, 'people', '#adminMain');
        await sleep(600);
        await shot(page, 'people');
    }],
    ['messages', async ({ page }) => {
        await dashboard(page, 'mails', '#adminMain');
        await sleep(600);
        await shot(page, 'messages');
    }],
    ['icons', async ({ page }) => {
        await dashboard(page, 'icons', '#iconManagerGrid');
        await sleep(600);
        await shot(page, 'icons');
    }],
    ['settings-design', async ({ page }) => {
        await dashboard(page, 'settings/theme', '#settingsPanel-theme');
        await shot(page, 'settings-design');
    }],
    ['settings-list-thumbnails', async ({ page }) => {
        await dashboard(page, 'settings/theme', '#settingsPanel-theme');
        await page.locator('.nb-list-thumbnail-settings').scrollIntoViewIfNeeded();
        await shot(page, 'settings-list-thumbnails', ['.nb-list-thumbnail-settings']);
    }],
    ['settings-modules', async ({ page }) => {
        await dashboard(page, 'settings/modules', '#settingsPanel-modules');
        await shot(page, 'settings-modules', ['#moduleHandbook + .toggle-slider']);
    }],
    ['newsletter-settings', async ({ page }) => {
        const root = process.env.HANDBOOK_ROOT;
        const config = path.join(root, 'content/settings.json');
        const settings = JSON.parse(fs.readFileSync(config, 'utf8'));
        settings.modules = {...settings.modules, newsletter: true};
        fs.writeFileSync(config, JSON.stringify(settings));
        const dir = path.join(root, 'content/newsletter');
        fs.mkdirSync(dir, {recursive: true});
        fs.writeFileSync(path.join(dir, 'lists.json'), JSON.stringify({lists:[{id:'list_articles', name:lang === 'de' ? 'Beiträge' : 'Articles'}]}));
        fs.writeFileSync(path.join(dir, 'settings.json'), JSON.stringify({postList:'list_articles'}));
        await dashboard(page, 'settings/newsletter', '#nlSet-postList');
        await page.locator('#nlSet-postList').scrollIntoViewIfNeeded();
        await shot(page, 'newsletter-settings', ['#nlSet-postList']);
    }],
    ['settings-ai', async ({ page }) => {
        await dashboard(page, 'settings/ai', '#settingsPanel-ai');
        await shot(page, 'settings-ai');
    }],
    ['users', async ({ page }) => {
        await dashboard(page, 'settings/users', '#settingsPanel-users');
        await shot(page, 'users');
    }],
    ['my-account', async ({ page }) => {
        await dashboard(page, 'settings/my-account', '#settingsPanel-my-account');
        await shot(page, 'my-account');
    }],
    ['backups', async ({ page }) => {
        await dashboard(page, 'backup', '#adminMain');
        await sleep(600);
        await shot(page, 'backups');
    }],
    ['system', async ({ page }) => {
        await dashboard(page, 'system', '#adminMain');
        await sleep(800);
        await shot(page, 'system');
    }],
    // Keep this last. The standard installation has no optional site menu.
    ['mega-menu', async ({ page }) => {
        const root = process.env.HANDBOOK_ROOT;
        if (!root || !path.basename(root).startsWith('nibbly-handbook-')) throw Error('Expected disposable handbook fixture');
        fs.copyFileSync(path.join(__dirname, 'fixtures/handbook-menu.php'), path.join(root, 'includes/site-menus.php'));
        const header = path.join(root, 'includes/header.php');
        fs.writeFileSync(header, fs.readFileSync(header, 'utf8').replace('</header>',
            "</header><?php echo nibblyMegaEditorButton('guides', $basePath, $currentLang); ?>"));
        await dashboard(page, 'menus', '[data-mx="visual"]');
        await shot(page, 'mega-overview', ['[data-mx="visual"]'], TOP(638));
        await frontend(page, '/', false);
        const launcher = page.locator('#admin-bar .admin-bar-btn-menu');
        await launcher.waitFor();
        await page.locator('[data-page-tools="visual"]').waitFor();
        await page.evaluate(() => document.fonts.ready);
        const box = await launcher.boundingBox();
        await shot(page, 'mega-toolbar', [launcher], {
            x: Math.max(0, Math.min(780, box.x - 315)), y: 0, width: 660,
            height: Math.floor((await page.locator('#admin-bar').boundingBox()).height)
        });
        await launcher.click();
        const designer = page.frameLocator('dialog[open] > iframe[src*="menuDesigner"]');
        const first = designer.frameLocator('.mv-view iframe').locator('[data-nb-link="start"]');
        await first.waitFor();
        await first.hover();
        await shot(page, 'mega-visual', [], TOP(790));
        await first.click();
        const dialog = designer.locator('.mx-dialog[open]:has(input[name="label"])');
        await dialog.waitFor();
        await shot(page, 'mega-entry', [], await around(page, dialog));
    }],
];

(async () => {
    const browser = await chromium.launch({ headless: true });
    try {
        const options = { viewport: { width: 1440, height: 900 }, deviceScaleFactor: 1.25, colorScheme: 'light', locale: lang };
        const setupContext = await browser.newContext(options);
        await setup(setupContext.request);
        seedDirectoryExamples();
        await setupContext.close();

        const guestContext = await browser.newContext(options);
        const guest = await guestContext.newPage();
        const context = await browser.newContext(options);
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await login(page);

        console.log(lang + ':');
        const failed = [];
        const groups = {
            'list-thumbnails': ['pages', 'news', 'events', 'people', 'settings-list-thumbnails'],
            directory: ['pages', 'page-editor', 'content-reference', 'sortable-list'],
            'menu-guide': ['adminbar', 'edit-mode', 'undo', 'sections', 'menus', 'mega-menu'],
        };
        for (const [name, take] of SHOTS) {
            if (only && !(Object.hasOwn(groups, only) ? groups[only].includes(name) : name.includes(only))) continue;
            try {
                await take({ page, guest });
            } catch (error) {
                failed.push(name);
                console.error('  ' + name + ' FAILED: ' + error.message.split('\n')[0]);
            }
        }
        if (errors.length) console.warn('Page errors:\n' + errors.join('\n'));
        if (failed.length) process.exitCode = 1;
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exit(1); });
