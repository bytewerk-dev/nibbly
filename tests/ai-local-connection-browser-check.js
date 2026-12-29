// Exercise the editor independently of any servers or keys installed on the developer's machine.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');

(async () => {
    const browser = await chromium.launch();
    try {
        const page = await browser.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        page.setDefaultTimeout(8000);
        const base = process.env.REVIEW_URL + '/admin/';
        const id = name => page.locator('#' + name);
        const runtime = () => page.evaluate(async () =>
            (await (await fetch('api.php?action=load-ai-settings')).json()).data.settings.localProfile);
        const edit = async type => {
            await page.locator('label:has([name="aiEditProfile"][value="' + type + '"])').click();
            await page.waitForFunction(local => currentAiSettings.localProfile === local, type === 'local');
        };
        const ollama = { name: 'Ollama', baseUrl: 'http://127.0.0.1:11434/v1', models: ['test-model'] };
        const studio = { name: 'LM Studio', baseUrl: 'http://127.0.0.1:1234/v1', models: ['another-model'] };
        let detected = [studio, ollama];
        let grpc = false;
        let submitted = '';
        let pendingFilename;
        let filenameCalls = 0;
        await page.route('**/admin/api.php', route => {
            const post = route.request().postData() || '';
            if (post.includes('ai-discover-local')) {
                return route.fulfill({ json: { success: true, data: { servers: detected, drawThingsBaseUrl: grpc ? 'grpcs://127.0.0.1:7859' : 'http://127.0.0.1:7860' } } });
            }
            if (post.includes('ai-generate-text') && post.includes('image-filename')) {
                filenameCalls++;
                pendingFilename(route);
                return;
            }
            if (post.includes('ai-generate-image')) {
                submitted = post;
                return route.fulfill({ json: { success: false, message: 'Captured locally' } });
            }
            if (post.includes('ai-list-models')) {
                return route.fulfill({ json: { success: true, data: { provider: 'openai-compatible', models: ollama.models } } });
            }
            return route.continue();
        });
        await page.goto(base + 'index.php');
        await id('username').fill('admin');
        await id('password').fill(process.env.REVIEW_PASSWORD);
        await page.locator('button[type=submit]').first().click();
        await page.waitForURL(/dashboard/);
        await page.goto(base + 'dashboard.php#settings/ai');
        await page.waitForFunction(() => currentAiSettings?.localProfile === false);
        await edit('local');
        await page.waitForFunction(() => document.getElementById('aiLocalServer').options.length === 3);
        assert.equal(await id('aiBaseUrl').inputValue(), '', 'do not choose between two servers');
        detected = [ollama];
        await id('aiDiscoverLocal').click();
        await page.waitForFunction(url => document.getElementById('aiBaseUrl').value === url, ollama.baseUrl);
        assert.equal(await runtime(), false);
        await id('aiImageService').selectOption('drawthings');
        assert(await id('aiImageServiceKeyGroup').isHidden());
        assert(await id('aiImageExtraGroup').isHidden());
        assert.match(await id('aiDrawThingsStatus').innerText(), /127\.0\.0\.1:7860/);
        assert.equal(await id('aiDrawThingsModel').inputValue(), 'flux_3_klein_q8p.ckpt');
        assert.equal(await id('aiDrawThingsMinutes').inputValue(), '45');
        await id('aiDrawThingsMinutes').fill('32');
        await id('aiDrawThingsModel').selectOption('moss_image_sft_q8p.ckpt');
        await page.locator('label:has(#aiEnabled)').click();
        if (!await id('aiFeatureImages').isChecked()) await page.locator('label:has(#aiFeatureImages)').click();
        for (const kind of ['chat', 'text']) {
            const column = id('aiModelCol_' + kind);
            await column.locator('.nb-combobox__toggle').click();
            await column.locator('.nb-combobox__option', { hasText: 'test-model' }).click();
        }
        assert(await id('aiSwitchProfile').isDisabled());
        await id('saveAiSettingsBtn').click();
        await page.waitForFunction(() => !document.getElementById('aiSwitchProfile').disabled);
        assert.equal(await runtime(), false, 'saving settings must not change the active connection');
        await Promise.all([page.waitForEvent('load'), id('aiSwitchProfile').click()]);
        await page.waitForFunction(() => currentAiSettings?.activeLocalProfile);
        assert.equal(await runtime(), true);
        assert.equal(await id('aiDrawThingsModel').inputValue(), 'moss_image_sft_q8p.ckpt');
        assert.equal(await id('aiDrawThingsMinutes').inputValue(), '32');
        detected = [studio];
        await id('aiDiscoverLocal').click();
        await page.waitForFunction(() => document.getElementById('aiLocalServer').options[1]?.text === 'LM Studio');
        assert.equal(await id('aiBaseUrl').inputValue(), ollama.baseUrl, 'keep previously saved server');
        await edit('site');
        assert(await id('aiDrawThingsLimitGroup').isHidden());
        assert(await id('aiDrawThingsMinutes').isDisabled());
        assert.equal(await id('aiImageService').locator('[value="drawthings"]').count(), 0);
        await id('aiChatModel').fill('new-remote');
        await id('saveAiSettingsBtn').click();
        await page.waitForFunction(() => currentAiSettings.chatModel === 'new-remote');
        assert.equal(await runtime(), true);
        await page.evaluate(() => switchTab('home'));
        assert.equal(await page.evaluate(() => currentAiSettings.chatModel), 'test-model');
        await page.evaluate(() => openAiImageGenerator('', '16:9'));
        await id('aiImageReferenceUpload').waitFor({ state: 'visible' });
        assert(await id('aiImageReferenceLibrary').isEnabled());
        const suggest = id('aiSuggestImageFilename');
        const filename = id('aiImageFilenameHint');
        const prompt = id('aiImagePrompt');
        assert(await suggest.isDisabled(), 'no text request for an empty prompt');
        await page.evaluate(() => updateAiAvailability({ ...currentAiSettings, features: { ...currentAiSettings.features, seoTextGeneration: false } }));
        assert(await suggest.isHidden());
        assert(await filename.isEnabled());
        await page.evaluate(() => updateAiAvailability(currentAiSettings));
        const description = 'Natural light and a wide angle, no lettering. A red cable car in the Alps.';
        await prompt.fill(description);
        const answer = async (result, duringRequest) => {
            const intercepted = new Promise(resolve => { pendingFilename = resolve; });
            await suggest.click();
            const route = await intercepted;
            assert(await suggest.isDisabled());
            assert(await id('aiGenerateImageButton').isDisabled());
            const request = route.request().postData();
            assert(request.includes(description) && request.includes('name="activeProfile"\r\n\r\nlocal'));
            assert(!request.includes('referenceImages'));
            if (duringRequest) await duringRequest();
            await route.fulfill({ json: result });
            await page.waitForFunction(() => !aiImageBusy);
        };
        const proposed = { success: true, data: { text: 'alpine-cable-car', suggestions: ['alpine-cable-car', 'red-cable-car', 'alps-in-snow'] } };
        await answer(proposed);
        assert.equal(await filename.inputValue(), proposed.data.text);
        assert.equal(await prompt.inputValue(), description);
        const choices = page.locator('#aiFilenameChoices button');
        assert.deepEqual(await choices.allTextContents(), proposed.data.suggestions);
        await choices.nth(1).click();
        assert.equal(await filename.inputValue(), 'red-cable-car');
        assert.equal(await choices.nth(1).getAttribute('aria-pressed'), 'true');
        assert.equal(filenameCalls, 1, 'choosing another name must not send a new text request');
        await answer(proposed, () => filename.fill('manual-name'));
        assert.equal(await filename.inputValue(), 'manual-name');
        await answer({ success: false, message: 'No suggestion' });
        assert.equal(await filename.inputValue(), 'manual-name');
        await answer(proposed, () => prompt.fill('A different subject'));
        assert.equal(await filename.inputValue(), 'manual-name');
        assert.equal(await choices.count(), 0, 'old suggestions are removed when the prompt changes');
        assert.equal(filenameCalls, 4);
        assert(await suggest.isEnabled());
        await prompt.fill('');
        assert(await suggest.isDisabled());
        assert.equal(await id('aiImageReference').evaluate(input => input.multiple), false);
        assert(await id('aiImageChangeGroup').isHidden());
        await id('aiImageReference').setInputFiles('assets/images/placeholder-image.webp');
        assert(await id('aiImageChangeGroup').isVisible());
        assert.equal(await id('aiImageChangeStrength').inputValue(), '60');
        await id('aiImageChangeStrength').press('ArrowLeft');
        assert.equal(await id('aiImageChangeStrengthValue').textContent(), '55%');
        await page.evaluate(() => addAiImageReferenceMedia(['/assets/images/sample.png']));
        assert.equal(await page.locator('.ai-reference-chip').count(), 1);
        assert.match(await id('aiImageReferenceList').textContent(), /sample.png/);
        await id('aiImageReferenceClear').click();
        assert(await id('aiImageChangeGroup').isHidden());
        // Exercise local masks without installing Draw Things or sending a real request.
        grpc = true;
        await page.evaluate(() => aiDiscoverLocal());
        await id('aiImageModelPicker').selectOption('flux_3_klein_q8p.ckpt');
        assert(await id('aiImageReference').evaluate(input => input.multiple));
        await page.evaluate(() => addAiImageReferenceMedia(['/assets/images/placeholder-image.webp']));
        await page.waitForFunction(() => document.getElementById('aiMaskCanvas').width > 1);
        const canvas = id('aiMaskCanvas');
        const scope = value => page.locator('.ai-mask-modes label:has(input[value="' + value + '"])');
        const area = () => page.evaluate(async () => {
            const data = new FormData();
            await aiMask.append(data);
            if (!data.has('useMask')) return 0;
            const img = await createImageBitmap(data.get('imageMask'));
            const tmp = document.createElement('canvas');
            tmp.width = img.width;
            tmp.height = img.height;
            const ctx = tmp.getContext('2d');
            ctx.drawImage(img, 0, 0);
            img.close();
            return ctx.getImageData(0, 0, tmp.width, tmp.height).data.reduce((count, v, i) => count + (i % 4 === 3 && v > 0 ? 1 : 0), 0);
        });
        assert.equal(await id('aiImageChangeStrength').inputValue(), '100');
        assert.equal(await area(), 0);
        await scope('exact').click();
        assert(await id('aiGenerateImageButton').isDisabled());
        await assert.rejects(area());
        await scope('flex').click();
        await scope('auto').click();
        assert(await id('aiGenerateImageButton').isEnabled());
        await canvas.click();
        assert(await id('aiImageChangeGroup').isHidden());
        assert(await id('aiImageFormat').isHidden());
        assert(await page.evaluate(() => aiMask.masked()));
        assert(await id('aiMaskPaddingGroup').isVisible());
        const flexPixels = await area();
        await id('aiMaskPadding').press('End');
        assert(await area() > flexPixels, 'the visible margin is included in the upload');
        await scope('exact').click();
        const exactPixels = await area();
        assert(exactPixels > 0 && exactPixels < flexPixels);
        assert(await id('aiMaskPaddingGroup').isHidden());
        await scope('auto').click();
        assert.equal(await area(), 0, 'full edit must ignore a paused selection');
        assert(await id('aiImageChangeGroup').isVisible());
        await scope('exact').click();
        assert.equal(await area(), exactPixels, 'switching does not destroy a selection');
        await canvas.press('Control+d');
        assert.equal(await area(), 0);
        await canvas.press('Control+z');
        assert.equal(await area(), exactPixels);
        await canvas.press('Control+Shift+z');
        assert.equal(await area(), 0);
        await id('aiMaskUndo').click();
        await id('aiMaskUndo').click();
        assert(await id('aiGenerateImageButton').isDisabled(), 'empty selection cannot edit the entire image');
        await id('aiMaskRedo').click();
        await id('aiMaskErase').click();
        await id('aiMaskDiameter').evaluate(input => { input.value = 120; });
        await canvas.click();
        assert(!await page.evaluate(() => aiMask.masked()));
        await id('aiMaskUndo').click();
        await scope('flex').click();
        const picker = id('aiImageModelPicker');
        const flux2 = 'flux_2_klein_4b_q6p.ckpt';
        const mini = 'minimax_h3_image_i4x.ckpt';
        for (const model of ['moss_image_sft_q8p.ckpt', 'anima_turbo_1.0_q8p.ckpt', mini, flux2]) {
            await picker.selectOption(model);
            assert.equal(await picker.inputValue(), model);
            assert(await page.evaluate(() => aiMask.masked()), 'keep the canvas on a compatible switch');
            assert.equal(await id('aiImageReference').evaluate(input => input.multiple), [mini, flux2].includes(model));
            assert.equal(await id('aiImageScale').inputValue(), model === mini ? '1024' : '512');
            if (model === mini) assert.match(await id('aiDrawThingsHint').innerText(), /<Picture 1>/);
        }
        await id('aiImageReference').setInputFiles('assets/images/placeholder-image.webp');
        assert(await page.evaluate(() => aiMask.masked()));
        assert.equal(await page.locator('.ai-reference-chip').count(), 2);
        await id('aiImageModelPicker').selectOption('moss_image_sft_q8p.ckpt');
        assert.equal(await picker.inputValue(), flux2);
        await picker.selectOption(mini);
        assert.equal(await picker.inputValue(), mini);
        grpc = false;
        await page.evaluate(() => aiDiscoverLocal());
        assert(await page.evaluate(() => aiMask.masked()), 'keep mask on disconnect');
        await id('aiImagePrompt').fill('Replace the selected object with a vase.');
        // A style sample uses one reference slot but must never become the canvas or change the mask.
        await page.evaluate(() => aiStyles.load([{
            id: 'ink', name: 'Ink', instructions: 'Ink outlines', references: ['/assets/images/sample-style.webp'],
            trim: true, webp: true, transparent: true
        }]));
        await page.locator('#aiStyleChoices [data-style-id="ink"]').click();
        assert(await page.evaluate(() => aiMask.masked()));
        assert.match(await id('aiImageReferenceName').textContent(), /3.*4/);
        await id('aiGenerateImageButton').click();
        await page.waitForFunction(() => !aiImageBusy);
        assert(submitted.includes('name="model"\r\n\r\n' + mini));
        assert(submitted.includes('name="imageStyle"\r\n\r\nink'));
        assert(submitted.includes('name="imageMask"; filename="mask.png"'));
        assert(submitted.includes('name="requireGrpc"\r\n\r\n1'));
        assert(submitted.includes('name="referenceOrder"\r\n\r\nmf'));
        await id('aiMaskReset').click();
        assert(!await page.evaluate(() => aiMask.masked()));
        await id('aiImageReferenceClear').click();
        assert(await id('aiMaskPanel').isHidden());
        assert.deepEqual(errors, []);
        console.log('PASS local discovery, profile activation, Draw Things model switches, masks, styles and references');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
