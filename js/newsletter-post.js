/* Shared newsletter tab for saved posts in both editors. */
(() => {
    const mailText = (key, count) => t('newsletter.' + key, {count});
    const esc = text => String(text).replace(/[&<>"']/g, ch => ({'&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;'}[ch]));
    window.NbPostMail = {
        enabled: document.currentScript.dataset.enabled !== '0',
        label: mailText('post_delivery'),
        async open(panel, post, request, isDirty) {
            panel.innerHTML = `<h3>${esc(mailText('post_delivery'))}</h3>
                <p data-mail-status role="status">${esc(mailText('loading'))}</p>
                <div class="nb-pt-actions">
                    <button type="button" class="nb-btn nb-btn--secondary" data-mail-first disabled>${esc(mailText('post_review'))}</button>
                    <button type="button" class="nb-btn nb-btn--secondary" data-mail-later hidden>${esc(mailText('post_review_later'))}</button>
                </div>`;
            const status = panel.querySelector('[data-mail-status]');
            const first = panel.querySelector('[data-mail-first]');
            const later = panel.querySelector('[data-mail-later]');
            const saveFirst = mailText('post_save_first');
            let timer;

            async function refresh() {
                try {
                    const data = await request('load-post-mail', {post}, true);
                    if (!status.isConnected) return;
                    if (!data.published) {
                        status.textContent = mailText('post_unpublished');
                        first.disabled = true;
                        later.hidden = true;
                        return;
                    }
                    const lines = [];
                    if (data.approved) lines.push(mailText('post_sent', data.sent));
                    if (data.queued) lines.push(mailText('queued_count', data.queued));
                    if (data.uncertain) lines.push(mailText('post_uncertain', data.uncertain));
                    if (data.failed) lines.push(mailText('failed_count', data.failed));
                    if (data.approved) {
                        lines.push(mailText('post_available', data.count));
                        if (data.resendableCount) lines.push(mailText('post_resendable', data.resendableCount));
                    } else {
                        lines.push(mailText('post_available', data.count));
                    }
                    status.textContent = lines.join(' ');
                    first.textContent = data.approved ? (data.queued || data.uncertain ? mailText('status_sending') : mailText('status_sent')) : mailText('post_review');
                    first.disabled = data.approved || !data.count;
                    later.hidden = !data.approved;
                    later.disabled = !data.count && !data.resendableCount;
                    if (data.queued || data.uncertain) timer = setTimeout(() => {
                        if (status.isConnected && !panel.hidden) refresh();
                    }, 6000);
                } catch (error) {
                    status.textContent = error.message;
                }
            }

            async function reviewMail(trigger) {
                if (isDirty()) { status.textContent = saveFirst; return; }
                clearTimeout(timer);
                trigger.disabled = true;
                try {
                    const review = await request('load-post-mail', {post, preview: '1'}, true);
                    if (!status.isConnected || panel.hidden) return;
                    if (!review.published || (!review.count && !review.resendableCount) || review.approved !== (trigger === later)) {
                        await refresh();
                        return;
                    }
                    const sentIds = new Set(Object.keys(review.resendable || {}));
                    const recipients = [...Object.entries(review.available), ...Object.entries(review.resendable || {})];
                    panel.innerHTML = `<h3 tabindex="-1">${esc(review.approved ? mailText('post_review_later') : mailText('post_review'))}</h3>
                        <p><strong>${esc(mailText('subject'))}</strong><br><span data-subject></span></p>
                        <label class="nb-pt-field"><span>${esc(mailText('post_intro'))}</span>
                            <textarea rows="2" maxlength="1000" data-intro></textarea>
                        </label>
                        <iframe title="${esc(mailText('preview'))}" sandbox referrerpolicy="no-referrer"></iframe>
                        <fieldset><legend>${esc(mailText('recipients'))}</legend>
                            <label><input type="checkbox" data-all> ${esc(mailText('post_select_all'))}</label>
                            <details><summary><svg class="nb-pt-chevron" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m9 5 7 7-7 7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>${esc(mailText('post_select_individual',recipients.length))}</summary><div data-people></div></details>
                        </fieldset>
                        <p role="status" data-feedback></p>
                        <div class="nb-pt-actions"><button type="button" class="nb-btn nb-btn--secondary" data-cancel>${esc(t('btn.cancel'))}</button>
                        <button type="button" class="nb-btn nb-btn--primary" data-send></button></div>`;
                    panel.querySelector('[data-subject]').textContent = review.mail.subject;
                    const intro = panel.querySelector('[data-intro]');
                    const frame = panel.querySelector('iframe');
                    intro.value = review.mail.intro;
                    frame.srcdoc = review.mail.html;
                    const preview = new DOMParser().parseFromString(review.mail.html, 'text/html');
                    const line = preview.querySelector('.nl-post-intro');
                    const introText = () => intro.value.replace(/\s+/gu, ' ').trim();
                    let previewTimer;
                    intro.oninput = () => {
                        clearTimeout(previewTimer);
                        previewTimer = setTimeout(() => {
                            if (!frame.isConnected) return;
                            line.textContent = introText();
                            line.hidden = !line.textContent;
                            frame.srcdoc = '<!doctype html>' + preview.documentElement.outerHTML;
                        }, 120);
                    };
                    panel.querySelector('h3').focus();
                    const list = panel.querySelector('[data-people]');
                    const all = panel.querySelector('[data-all]');
                    const send = panel.querySelector('[data-send]');
                    const cancel = panel.querySelector('[data-cancel]');
                    const feedback = panel.querySelector('[data-feedback]');
                    const boxes = recipients.map(([id, email]) => {
                        const label = document.createElement('label');
                        const box = document.createElement('input');
                        box.type = 'checkbox';
                        box.value = id;
                        box.checked = !review.approved && !sentIds.has(id);
                        const address = document.createElement('span');
                        address.textContent = email;
                        if (sentIds.has(id)) {
                            label.className = 'nb-pt-mail-sent';
                            const note = document.createElement('small');
                            note.textContent = mailText('status_sent');
                            address.append(' ', note);
                        }
                        label.append(box, address);
                        list.append(label);
                        return box;
                    });
                    const availableBoxes = boxes.filter(box => !sentIds.has(box.value));
                    all.disabled = availableBoxes.length === 0;
                    function update() {
                        const count = boxes.filter(box => box.checked).length;
                        const availableChecked = availableBoxes.filter(box => box.checked).length;
                        all.checked = availableChecked > 0 && availableChecked === availableBoxes.length;
                        all.indeterminate = availableChecked > 0 && !all.checked;
                        send.disabled = !count;
                        send.textContent = mailText('post_send_count', count);
                    }
                    all.onchange = () => { availableBoxes.forEach(box => { box.checked = all.checked; }); update(); };
                    list.onchange = update;
                    update();
                    const back = async () => {
                        await window.NbPostMail.open(panel, post, request, isDirty);
                        if (panel.isConnected && !panel.hidden) {
                            (panel.querySelector('button:not(:disabled):not([hidden])') || panel.closest('.nb-page-tools').querySelector('[data-tab=newsletter]')).focus();
                        }
                    };
                    cancel.onclick = back;
                    send.onclick = async () => {
                        if (isDirty()) { feedback.textContent = saveFirst; return; }
                        const ids = boxes.filter(box => box.checked).map(box => box.value);
                        send.disabled = cancel.disabled = true;
                        intro.readOnly = true;
                        panel.querySelector('fieldset').disabled = true;
                        try {
                            let mode = 'selected';
                            if (ids.some(id => sentIds.has(id))) mode = 'selected-with-resends';
                            else if (!review.approved && ids.length === availableBoxes.length) mode = 'all';
                            await request('approve-post-mail', {post, revision: review.revision, mode, recipients: JSON.stringify(ids), intro: introText()});
                            if (send.isConnected) await back();
                        } catch (error) {
                            feedback.textContent = error.message;
                            intro.readOnly = false;
                            cancel.disabled = false;
                        }
                    };
                } catch (error) {
                    status.textContent = error.message;
                    trigger.disabled = false;
                }
            }
            first.onclick = () => reviewMail(first);
            later.onclick = () => reviewMail(later);
            await refresh();
        }
    };
})();
