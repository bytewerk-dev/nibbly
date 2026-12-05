// Trusted, bundled SVG timelines. Editable SVG markup remains a static poster.
const files = new Map();
const ns = 'http://www.w3.org/2000/svg';

export async function loadSvgTimeline(group, key, signal) {
    if (!/^(line-md|lucide-animated)\/[a-z0-9]+(?:-[a-z0-9]+)*$/.test(key)) return;
    if (!files.has(key)) {
        const url = new URL('./icon-animations/' + key + '.svg', import.meta.url);
        files.set(key, fetch(url).then(async response => {
            if (!response.ok) throw Error(response.statusText);
            const svg = new DOMParser().parseFromString(await response.text(), 'image/svg+xml').documentElement;
            if (svg.namespaceURI !== ns || svg.localName !== 'svg' || !(Number(svg.dataset.duration) > 0)) {
                throw Error('Invalid icon timeline');
            }
            return svg;
        }).catch(error => { files.delete(key); throw error; }));
    }
    const asset = await files.get(key);
    if (!signal.aborted) return new SvgTimeline(group, asset);
}

// The shared clip controller uses frame positions. For a native SVG one frame
// unit is one millisecond, so partial and reversed clips can seek the SMIL clock.
class SvgTimeline {
    constructor(group, asset) {
        this.svg = group.ownerSVGElement;
        this.poster = document.createElementNS(ns, 'g');
        this.poster.append(...group.childNodes);
        this.layers = document.createElementNS(ns, 'g');
        this.layers.append(...Array.from(asset.children, child => document.importNode(child, true)));
        group.append(this.poster, this.layers);
        this.posterAtStart = asset.hasAttribute('data-static-poster');
        this.firstFrame = 0;
        this.currentRawFrame = 0;
        this.totalFrames = this.duration = Math.round(Number(asset.dataset.duration) * 1000) + 1;
        this.loopStart = Math.round(Number(asset.dataset.loopStart || 0) * 1000);
        this.direction = 1;
        this.isPaused = true;
        this.svg.pauseAnimations();
        this.tick = this.tick.bind(this);
    }

    addEventListener(type, listener) { if (type === 'complete') this.onComplete = listener; }
    setDirection(value) { this.direction = value; }
    setSegment(start, end) {
        this.firstFrame = start;
        this.totalFrames = end - start;
    }

    draw() {
        const position = this.firstFrame + this.currentRawFrame;
        const poster = this.posterAtStart && this.isPaused && position === 0;
        this.poster.style.display = poster ? '' : 'none';
        this.layers.style.display = poster ? 'none' : '';
        this.svg.setCurrentTime(position / 1000);
    }

    goToAndStop(frame) {
        this.pause();
        this.currentRawFrame = frame;
        this.draw();
    }

    play() {
        if (!this.isPaused) return;
        this.isPaused = false;
        this.previous = performance.now();
        this.draw();
        this.request = requestAnimationFrame(this.tick);
    }

    tick(now) {
        if (this.isPaused) return;
        const next = this.currentRawFrame + this.direction * Math.max(0, now - this.previous);
        this.previous = Math.max(this.previous, now);
        const end = this.totalFrames - 1;
        // Material Line loops can start with a separate, one-time drawing phase.
        const start = this.loop && this.firstFrame === 0 && this.totalFrames === this.duration ? this.loopStart : 0;
        if (this.direction > 0 ? next >= end : next < start) {
            if (!this.loop) {
                this.goToAndStop(this.direction > 0 ? end : 0);
                this.onComplete?.();
                return;
            }
            const span = Math.max(1, end - start);
            this.currentRawFrame = start + ((next - start) % span + span) % span;
        } else {
            this.currentRawFrame = next;
        }
        this.draw();
        this.request = requestAnimationFrame(this.tick);
    }

    pause() {
        cancelAnimationFrame(this.request);
        this.isPaused = true;
    }

    destroy() {
        this.pause();
        this.poster.replaceWith(...this.poster.childNodes);
        this.layers.remove();
    }
}
