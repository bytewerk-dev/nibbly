<?php if (!defined('NIBBLY_DASHBOARD')) { http_response_code(404); exit; } ?>
// The brush runs at the orientation and aspect ratio of the original. Only the mask alpha is used for the selection.
var aiMask = (function() {
    const byId = id => document.getElementById(id);
    const panel = byId('aiMaskPanel');
    if (!panel) return null;
    const canvas = byId('aiMaskCanvas');
    const ink = canvas.getContext('2d', { willReadFrequently: true });
    const margin = byId('aiMaskMargin');
    const padding = byId('aiMaskPadding');
    const modes = panel.querySelectorAll('input[name="aiMaskMode"]');
    const strength = byId('aiImageChangeStrength');
    let scope = 'auto', preferred = 'flex', strengthAdjusted = false;
    let cleared = null;
    const photo = byId('aiMaskPhoto');
    const radius = byId('aiMaskDiameter');
    const cursor = byId('aiMaskCursor');
    let original = null, url = '', mode = 'paint', strokes = [], undone = [], active = null;
    let ready = false, painted = false, grpc = false;

    let lastModel = '', installed = null;
    function spec(value = byId('aiImageModelPicker').value) {
        return aiImageServiceId() === 'drawthings' ? aiImageModelInfo('drawthings', value) : null;
    }
    function available() { return grpc && !!spec()?.grpc?.mask; }
    function limit() { return available() ? spec().grpc.maxReferences : 1; }
    function selecting() { return available() && !!original && scope !== 'auto'; }
    function masked() { return selecting() && painted; }
    function needsSelection() { return selecting() && !painted; }
    function selectScope(value) {
        scope = value;
        if (scope !== 'auto') preferred = scope;
        else tool('paint');
        update();
    }
    modes.forEach(input => input.addEventListener('change', () => selectScope(input.value)));
    strength.addEventListener('input', event => { if (event.isTrusted) strengthAdjusted = true; });
    function updateStrength(enabled) {
        if (strengthAdjusted || aiImageServiceId() !== 'drawthings') return;
        // Instruction-based editing needs full strength. Keep the gentler default for img2img.
        const value = enabled && limit() > 1 ? '100' : '60';
        if (strength.value === value) return;
        strength.value = value;
        strength.dispatchEvent(new Event('input'));
    }
    function update() {
        const enabled = available();
        const useMask = selecting();
        const model = spec();
        const hint = byId('aiDrawThingsHint');
        let message = model?.hint;
        if (model?.grpc?.required && !grpc) message = 'ai.drawthings_grpc';
        if (model && installed && !installed.includes(model.id)) message = 'ai.drawthings_missing';
        hint.hidden = !message;
        hint.textContent = message ? t(message) : '';
        if (model && (!painted || enabled) && aiImageReferences.length <= limit()) lastModel = model.id;
        panel.hidden = !enabled || !original;
        panel.dataset.mode = scope;
        modes.forEach(input => { input.checked = input.value === scope; });
        margin.hidden = scope !== 'flex' || !painted;
        byId('aiMaskPaddingGroup').hidden = scope !== 'flex';
        byId('aiMaskUndo').disabled = !strokes.length && !cleared;
        byId('aiMaskRedo').disabled = !undone.length;
        byId('aiMaskReset').disabled = !painted;
        const hintKey = scope === 'auto' ? (painted ? 'ai.mask_paused' : 'ai.mask_hint')
            : (scope === 'flex' ? 'ai.mask_flex_hint' : 'ai.mask_active');
        byId('aiMaskHint').textContent = t(hintKey);
        if (aiImageServiceId() === 'drawthings') {
            byId('aiGenerateImageButton').disabled = !dashboardAiImageUsable || !!aiImageBusy ||
                !byId('aiImageModelPicker').value || needsSelection();
        }
        updateStrength(enabled);
        byId('aiImageChangeGroup').hidden = aiImageServiceId() !== 'drawthings' || aiImageReferences.length !== 1 || useMask;
        byId('aiImageSizePicker').closest('.form-group').hidden = useMask;
        byId('aiImageFormat').closest('.ai-image-options-grid').hidden = useMask;
        byId('aiImageReference').multiple = !model || limit() > 1;
        if (currentAiSettings && typeof updateAiImageRatioIcon === 'function') updateAiImageRatioIcon();
    }
    function setSource() {
        const first = aiImageReferences[0] || null;
        // A model refresh must never turn a masked submission into a whole-image edit.
        if (painted && original === first && !available()) {
            update();
            return;
        }
        const ref = available() ? first : null;
        if (original === ref) { update(); return; }
        if (url) URL.revokeObjectURL(url);
        original = ref;
        scope = 'auto';
        preferred = 'flex';
        strengthAdjusted = false;
        cleared = null;
        ready = painted = false;
        cursor.hidden = true;
        tool('paint');
        strokes = []; undone = []; active = null;
        canvas.width = canvas.height = 1;
        url = ref?.file ? URL.createObjectURL(ref.file) : '';
        photo.removeAttribute('src');
        if (ref) {
            photo.onload = () => {
                if (original !== ref) return;
                const scale = Math.min(1, 2048 / Math.max(photo.naturalWidth, photo.naturalHeight));
                canvas.width = Math.max(1, Math.round(photo.naturalWidth * scale));
                canvas.height = Math.max(1, Math.round(photo.naturalHeight * scale));
                margin.width = canvas.width;
                margin.height = canvas.height;
                ready = true;
            };
            photo.onerror = () => { if (original === ref) showToast(t('ai.drawthings_invalid_reference'), 'error'); };
            photo.src = url || ref.path;
        }
        update();
    }
    function tool(next) {
        mode = next;
        byId('aiMaskBrush').setAttribute('aria-pressed', String(mode === 'paint'));
        byId('aiMaskErase').setAttribute('aria-pressed', String(mode === 'erase'));
    }
    function draw(stroke, from, to, ctx = ink) {
        ctx.globalCompositeOperation = stroke.erase ? 'destination-out' : 'source-over';
        ctx.strokeStyle = '#ff405e';
        ctx.lineCap = 'round';
        ctx.lineWidth = stroke.width;
        ctx.beginPath();
        ctx.moveTo(from.x, from.y);
        ctx.lineTo(to.x + 0.001, to.y);
        ctx.stroke();
    }
    function replayStroke(stroke, ctx) {
        stroke.points.forEach((point, i) => draw(stroke, stroke.points[i - 1] || point, point, ctx));
    }
    // Expand the actual selection, including holes and disconnected components. A
    // two-pass distance transform keeps the cost independent of the margin radius.
    // Preview and upload share this canvas, so the lighter band is the real limit.
    function expandMask(pixels) {
        const { width: w, height: h } = canvas;
        const reach = Math.max(1, Math.round(Math.min(w, h) * Number(padding.value) / 100));
        const dist = new Float32Array(w * h);
        const diag = Math.SQRT2;
        for (let i = 0; i < dist.length; i++) {
            if (pixels.data[i * 4 + 3]) continue;
            const left = i % w > 0;
            let d = left ? dist[i - 1] + 1 : Infinity;
            if (i >= w) {
                d = Math.min(d, dist[i - w] + 1);
                if (left) d = Math.min(d, dist[i - w - 1] + diag);
                if (i % w < w - 1) d = Math.min(d, dist[i - w + 1] + diag);
            }
            dist[i] = d;
        }
        const rgba = pixels.data;
        for (let i = dist.length - 1; i >= 0; i--) {
            const right = i % w < w - 1;
            let d = right ? Math.min(dist[i], dist[i + 1] + 1) : dist[i];
            if (i + w < dist.length) {
                d = Math.min(d, dist[i + w] + 1);
                if (right) d = Math.min(d, dist[i + w + 1] + diag);
                if (i % w > 0) d = Math.min(d, dist[i + w - 1] + diag);
            }
            dist[i] = d;
            if (d <= reach) {
                const j = i * 4;
                rgba[j] = 255; rgba[j + 1] = 64; rgba[j + 2] = 94; rgba[j + 3] = 255;
            }
        }
        const ctx = margin.getContext('2d');
        ctx.putImageData(pixels, 0, 0);
        // Explicit eraser strokes also protect the buffer. Restore any later repaint.
        for (const stroke of strokes) if (stroke.erase) replayStroke(stroke, ctx);
        ctx.globalCompositeOperation = 'source-over';
        ctx.drawImage(canvas, 0, 0);
    }
    function changed() {
        const pixels = ink.getImageData(0, 0, canvas.width, canvas.height);
        painted = new Uint32Array(pixels.data.buffer).some(pixel => pixel !== 0);
        if (painted) expandMask(pixels);
        update();
    }
    function replay() {
        ink.clearRect(0, 0, canvas.width, canvas.height);
        for (const stroke of strokes) replayStroke(stroke, ink);
        if (scope === 'auto' && strokes.length) scope = preferred;
        changed();
    }
    function point(event) {
        const rect = canvas.getBoundingClientRect();
        const x = event.clientX - rect.left, y = event.clientY - rect.top;
        cursor.hidden = event.pointerType === 'touch';
        cursor.style.left = x + 'px'; cursor.style.top = y + 'px';
        cursor.style.width = cursor.style.height = radius.value + 'px';
        return { x: x * canvas.width / rect.width, y: y * canvas.height / rect.height };
    }
    canvas.addEventListener('pointerdown', event => {
        if (!ready || active || event.button !== 0 || !dashboardAiImageUsable) return;
        canvas.focus({ preventScroll: true });
        canvas.setPointerCapture(event.pointerId);
        // Show the very first brush stroke immediately. Defer any layout changes
        // until pointer release so the image never moves underneath the pointer.
        if (scope === 'auto') scope = preferred;
        panel.dataset.mode = scope;
        const first = point(event);
        active = { id: event.pointerId, erase: mode === 'erase' || event.altKey, width: radius.value * canvas.width / canvas.getBoundingClientRect().width, points: [first] };
        draw(active, first, first);
    });
    canvas.addEventListener('pointermove', event => {
        const next = point(event);
        if (!active || active.id !== event.pointerId) return;
        draw(active, active.points[active.points.length - 1], next);
        active.points.push(next);
    });
    canvas.addEventListener('pointerleave', () => { cursor.hidden = true; });
    canvas.addEventListener('lostpointercapture', event => {
        if (!active || event.pointerId !== active.id) return;
        strokes.push(active); active = null; undone = []; cleared = null;
        changed();
    });
    function chooseTool(next) {
        if (scope === 'auto') selectScope(preferred);
        tool(next);
    }
    byId('aiMaskBrush').onclick = () => chooseTool('paint');
    byId('aiMaskErase').onclick = () => chooseTool('erase');
    byId('aiMaskUndo').onclick = () => {
        if (active) return;
        if (cleared) {
            strokes = cleared;
            cleared = null;
            undone.push(null); // Redo the clear after any restored strokes.
        } else if (strokes.length) undone.push(strokes.pop());
        replay();
    };
    function clearMask() {
        cleared = strokes;
        strokes = [];
        scope = 'auto'; tool('paint'); replay();
    }
    byId('aiMaskRedo').onclick = () => {
        if (active || !undone.length) return;
        const stroke = undone.pop();
        if (!stroke) return clearMask();
        strokes.push(stroke);
        replay();
    };
    byId('aiMaskReset').onclick = () => {
        if (active || !painted) return;
        undone = [];
        clearMask();
    };
    padding.oninput = () => {
        byId('aiMaskPaddingValue').textContent = padding.value + ' %';
        if (painted) expandMask(ink.getImageData(0, 0, canvas.width, canvas.height));
    };
    panel.addEventListener('keydown', event => {
        if (active || event.altKey || !dashboardAiImageUsable) return;
        const key = event.key.toLowerCase();
        if (event.metaKey || event.ctrlKey) {
            if (key === 'd') byId('aiMaskReset').click();
            else if (key === 'z') byId(event.shiftKey ? 'aiMaskRedo' : 'aiMaskUndo').click();
            else return;
        } else if (key === 'b' || key === 'e') {
            chooseTool(key === 'b' ? 'paint' : 'erase');
        } else if (key === '[' || key === ']') {
            if (key === '[') radius.stepDown(2);
            else radius.stepUp(2);
            radius.oninput();
        } else return;
        event.preventDefault();
        event.stopPropagation();
    });
    radius.oninput = () => {
        byId('aiMaskDiameterValue').textContent = radius.value + ' px';
        cursor.style.width = cursor.style.height = radius.value + 'px';
    };
    return {
        available, masked, needsSelection, setSource, limit,
        allowModel(picker) {
            const next = spec(picker.value)?.grpc;
            if (aiImageServiceId() !== 'drawthings' || ((!painted || next?.mask) &&
                aiImageReferences.length <= (next?.maxReferences || 1))) return true;
            picker.value = lastModel;
            showToast(t('ai.mask_requires_grpc'), 'error');
            return false;
        },
        setGrpc(value, models) {
            // Keep pending edits on disconnect. The server verifies gRPC again before dispatch.
            if (!value && (scope !== 'auto' || painted || aiImageReferences.length > 1)) return;
            grpc = value;
            installed = value && Array.isArray(models) ? models : null;
            updateAiImageReferences();
        },
        async append(data) {
            if (active || (!available() && (painted || aiImageServiceId() === 'drawthings' && aiImageReferences.length > 1))) {
                throw new Error(t('ai.mask_requires_grpc'));
            }
            if (!available() || !original) return;
            if (!ready) throw new Error(t('ai.drawthings_invalid_reference'));
            data.append('requireGrpc', '1');
            data.append('referenceOrder', aiImageReferences.map(r => r.file ? 'f' : 'm').join(''));
            if (scope === 'auto') return;
            if (!painted) throw new Error(t('ai.mask_invalid'));
            const selected = scope === 'flex' ? margin : canvas;
            const blob = await new Promise(resolve => selected.toBlob(resolve, 'image/png'));
            if (!blob) throw new Error(t('ai.mask_invalid'));
            data.append('useMask', '1');
            data.append('imageMask', blob, 'mask.png');
        }
    };
})();
