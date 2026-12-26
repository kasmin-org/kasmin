/*
 * The grid of the dashboard (resources/views/filament/dashboard/page.blade.php): places the blocks, moves and resizes them by dragging, with
 * the keys of the arrows and with the menu of each block. The rules are those of App\Support\Dashboard\Grid: twelve columns, no
 * overlapping, no gaps between a block and what is above it.
 *
 * A block without a height of its own is as high as its content. Only the browser knows that height, so it places the blocks anew when
 * a content changes, and sends the heights along with the next move. Below 1024 px the blocks stand in one column (CSS alone).
 */
const wide = window.matchMedia('(width >= 64rem)');

/** The blocks from top to bottom, each moved up as far as it goes; "first" wins a place two blocks want. */
export function settle(blocks, columns, first = null) {
    const order = (a, b) => a.y - b.y || (b.id === first) - (a.id === first) || a.x - b.x;
    const filled = Array(columns).fill(0);
    const settled = [...blocks].sort(order).map((block) => {
        const y = Math.max(...filled.slice(block.x, block.x + block.w));
        filled.fill(y + block.h, block.x, block.x + block.w);
        return { ...block, y };
    });
    return settled.sort((a, b) => a.y - b.y || a.x - b.x);
}

const beside = (a, b) => a.x < b.x + b.w && b.x < a.x + a.w; // share a column
const level = (a, b) => a.y < b.y + b.h && b.y < a.y + a.h; // share a row

/** The blocks after one step of a block, or null when it goes no further. */
export function step(blocks, id, what, { columns, minWidth, minHeight, maxHeight }) {
    const list = blocks.map((block) => ({ ...block }));
    const me = list.find((block) => block.id === id);
    const others = list.filter((block) => block !== me);
    const before = JSON.stringify(settle(blocks, columns));
    let first = id;
    if (what === 'up') {
        const above = others.filter((b) => beside(b, me) && b.y < me.y).sort((a, b) => b.y - a.y)[0];
        if (! above) return null;
        me.y = above.y;
    } else if (what === 'down') {
        const below = others.filter((b) => beside(b, me) && b.y > me.y).sort((a, b) => a.y - b.y)[0];
        if (! below) return null;
        below.y = me.y;
        first = below.id;
    } else if (what === 'left' || what === 'right') {
        const left = what === 'left';
        const next = others.filter((b) => level(b, me) && (left ? b.x + b.w === me.x : b.x === me.x + me.w))[0];
        if (next && me.w + next.w <= columns) {
            const start = Math.min(me.x, next.x);
            me.x = left ? start : start + next.w;
            next.x = left ? start + me.w : start;
            next.y = me.y = Math.min(me.y, next.y);
        } else {
            me.x += left ? -1 : 1;
        }
        if (me.x < 0 || me.x + me.w > columns) return null;
    } else if (what === 'earlier' || what === 'later') {
        // One column: the block and the one before (or after) it change their order. Side by side on a wide screen they stay so if they can.
        const reading = settle(blocks, columns);
        const at = reading.findIndex((b) => b.id === id);
        const [upper, lower] = what === 'earlier' ? [reading[at - 1], reading[at]] : [reading[at], reading[at + 1]];
        if (! upper || ! lower) return null;
        const start = Math.min(upper.x, lower.x);
        const y = Math.min(upper.y, lower.y);
        const ways = [{ [lower.id]: { x: Math.min(upper.x, columns - lower.w), y: upper.y } }];
        if (level(upper, lower) && upper.w + lower.w <= columns) {
            ways.unshift({ [lower.id]: { x: start, y }, [upper.id]: { x: start + lower.w, y } });
        }
        for (const way of ways) {
            const result = settle(reading.map((b) => ({ ...b, ...way[b.id] })), columns, lower.id);
            const place = (one) => result.findIndex((b) => b.id === one.id);
            if (place(lower) < place(upper)) return result;
        }
        return null;
    } else if (what === 'wider') {
        if (me.x + me.w < columns) me.w += 1; else if (me.x > 0) { me.x -= 1; me.w += 1; }
    } else if (what === 'narrower') {
        me.w = Math.max(minWidth, me.w - 1);
    } else if (what === 'higher' || what === 'lower') {
        me.h = Math.min(maxHeight, Math.max(minHeight, me.h + (what === 'higher' ? 1 : -1)));
        me.fit = false;
    } else if (what === 'fit') {
        me.fit = true;
    }
    const result = settle(list, columns, first);
    return JSON.stringify(result) === before ? null : result;
}

/** Puts an element on the grid; what is as it should be is not written again (the page watches for changes). */
function put(element, { x, y, w, h }) {
    Object.entries({ '--x': x + 1, '--y': y + 1, '--w': w, '--h': h }).forEach(([name, value]) => {
        if (element.style.getPropertyValue(name).trim() !== String(value)) {
            element.style.setProperty(name, value);
        }
    });
}

document.addEventListener('alpine:init', () => {
    // A note: saved while it is written, one after the other. When somebody else has written into it, the newer text is shown beside what was
    // typed, and nothing is saved until the person has decided.
    window.Alpine.data('kasminNote', ({ text, seen }) => ({
        last: text,
        seen,
        newer: null,
        state: '',
        busy: false,

        async save() {
            const typed = this.$refs.note.value;
            if (this.busy || this.newer !== null || this.state === 'gone' || typed === this.last) return;
            this.busy = true;
            let answer = null;
            try {
                answer = await this.$wire.saveNote(typed, this.seen);
            } finally {
                this.busy = false;
            }
            this.seen = answer?.seen ?? this.seen;
            if (answer?.gone) {
                this.state = 'gone';
            } else if (answer?.newer !== undefined) {
                this.newer = answer.newer;
            } else if (answer?.seen) {
                this.last = typed;
                this.state = 'saved';
                this.save(); // what was typed meanwhile
            }
        },
        /** Saves what was typed instead of the newer text. */
        keep() {
            this.last = null;
            this.newer = null;
            this.save();
        },
        take() {
            this.$refs.note.value = this.last = this.newer;
            this.newer = null;
            this.state = '';
        },
    }));

    window.Alpine.data('kasminDashboard', (config) => ({
        moving: false,
        said: '',
        // Named here, or Alpine would keep them in the page around: one value for both grids.
        grid: null,
        sizes: null,
        changes: null,
        onWidth: null,
        waiting: null,

        init() {
            this.grid = this.$root;
            this.sizes = new ResizeObserver(() => this.later());
            this.changes = new MutationObserver(() => this.later());
            this.watch();
            this.onWidth = () => this.later();
            wide.addEventListener('change', this.onWidth);
            // The server drew the page again: its places and new blocks count.
            this.changes.observe(this.grid, { childList: true, attributes: true, subtree: true, attributeFilter: ['style', 'data-placed', 'data-x', 'data-y', 'data-w', 'data-h', 'data-fit'] });
            this.draw(this.blocks());
        },
        destroy() {
            this.sizes.disconnect();
            this.changes.disconnect();
            wide.removeEventListener('change', this.onWidth);
        },
        watch() {
            this.grid.querySelectorAll(':scope > [data-block] > .kasmin-block-inner').forEach((inner) => this.sizes.observe(inner));
        },
        later() {
            if (this.moving || this.waiting) return;
            this.waiting = requestAnimationFrame(() => {
                this.waiting = null;
                this.watch();
                this.draw(this.blocks());
            });
        },

        element(id) { return this.grid.querySelector(`:scope > [data-block="${CSS.escape(id)}"]`); },
        /** One row and the gap below it, in pixels. */
        unit() {
            const style = getComputedStyle(this.grid);
            const gap = parseFloat(style.columnGap) || 0;
            const width = (this.grid.clientWidth + gap) / config.columns;
            return { row: parseFloat(style.getPropertyValue('--row')) * parseFloat(getComputedStyle(document.documentElement).fontSize) + gap, column: width, gap };
        },
        /** The blocks as they stand; in the grid one without a height of its own with the height of its content. */
        blocks() {
            const { row, gap } = this.unit();
            const blocks = [...this.grid.querySelectorAll(':scope > [data-block]')].map((element) => {
                const { block: id, x, y, w, h } = element.dataset;
                const fit = 'fit' in element.dataset;
                const content = wide.matches && fit ? Math.ceil((element.firstElementChild.offsetHeight + 2 + gap) / row) : 0;
                return { id, x: +x, y: +y, w: +w, h: content ? Math.min(config.maxHeight, Math.max(config.minHeight, content)) : +h, fit };
            });
            return settle(blocks, config.columns);
        },
        draw(blocks, except = null) {
            this.grid.toggleAttribute('data-placed', true);
            blocks.forEach((block) => {
                const element = this.element(block.id);
                if (element && block.id !== except) {
                    put(element, block);
                }
            });
        },
        async save(blocks, focus) {
            // The new places count at once, not only when the server has answered.
            blocks.forEach((block) => {
                const element = this.element(block.id);
                if (element) {
                    Object.assign(element.dataset, { x: block.x, y: block.y, w: block.w, h: block.h });
                    element.toggleAttribute('data-fit', block.fit);
                }
            });
            this.draw(blocks);
            await this.$wire.arrangeBlocks(this.grid.dataset.grid, blocks);
            if (focus) {
                document.getElementById(focus)?.focus(); // moving an element in the page takes the focus from it
            }
        },
        say(blocks, id) {
            const block = blocks?.find((b) => b.id === id);
            this.said = block ? config.texts.place.replace(':row', blocks.indexOf(block) + 1).replace(':count', blocks.length).replace(':column', block.x + 1).replace(':width', block.w) : config.texts.end;
        },

        step(id, what, from = 'menu') {
            const result = step(this.blocks(), id, what, config);
            this.say(result, id);
            if (result) {
                this.save(result, `${from}-${this.grid.dataset.grid}-${id}`);
            }
        },
        key(event) {
            const move = { ArrowUp: 'up', ArrowDown: 'down', ArrowLeft: 'left', ArrowRight: 'right' };
            const size = { ArrowUp: 'lower', ArrowDown: 'higher', ArrowLeft: 'narrower', ArrowRight: 'wider' };
            let what = (event.shiftKey ? size : move)[event.key];
            if (! what) return;
            event.preventDefault();
            if (! wide.matches) {
                what = { up: 'earlier', down: 'later' }[what];
            }
            if (what) {
                this.step(event.target.closest('[data-block]').dataset.block, what, 'grip');
            }
        },

        /** Follows the pointer until it is let go; "place" says where the block goes, Escape takes it back. */
        follow(event, place, dragged) {
            if (event.button !== 0 || ! wide.matches) return;
            event.preventDefault();
            const element = event.target.closest('[data-block]');
            const id = element.dataset.block;
            const start = this.blocks();
            const me = start.find((block) => block.id === id);
            const origin = { x: event.pageX, y: event.pageY };
            const size = { width: element.offsetWidth, height: element.offsetHeight };
            let result = null;
            this.moving = true;
            element.toggleAttribute('data-moving', true);
            const move = (e) => {
                const by = { x: e.pageX - origin.x, y: e.pageY - origin.y };
                result = place(start, me, by, size);
                const target = result.find((block) => block.id === id);
                this.draw(result, dragged ? id : null);
                put(this.$refs.target, target);
                if (dragged) {
                    element.style.transform = `translate(${by.x}px, ${by.y}px)`;
                }
                // At the edge of the window the page scrolls along.
                if (e.clientY > window.innerHeight - 60) window.scrollBy(0, 12);
                if (e.clientY < 90) window.scrollBy(0, -12);
            };
            const end = (e) => {
                window.removeEventListener('pointermove', move);
                window.removeEventListener('pointerup', end);
                window.removeEventListener('pointercancel', end);
                window.removeEventListener('keydown', cancel);
                element.toggleAttribute('data-moving', false);
                element.style.transform = '';
                this.moving = false;
                const same = JSON.stringify(result) === JSON.stringify(start);
                if (e.type === 'pointerup' && result && ! same) {
                    this.say(result, id);
                    this.save(result);
                } else {
                    this.draw(start);
                }
            };
            const cancel = (e) => e.key === 'Escape' && end(e);
            window.addEventListener('pointermove', move);
            window.addEventListener('pointerup', end);
            window.addEventListener('pointercancel', end);
            window.addEventListener('keydown', cancel);
        },
        drag(event) {
            const { row, column } = this.unit();
            this.follow(event, (start, me, by) => {
                const others = settle(start.filter((block) => block !== me), config.columns);
                const x = Math.min(config.columns - me.w, Math.max(0, me.x + Math.round(by.x / column)));
                let y = Math.max(0, me.y + Math.round(by.y / row));
                // Over the upper half of a block it goes above it, over the lower half below it.
                const under = others.filter((b) => beside(b, { x, w: me.w }) && b.y <= y && y < b.y + b.h);
                const above = under.filter((b) => y < b.y + b.h / 2);
                if (under.length) {
                    y = above.length ? Math.min(...above.map((b) => b.y)) : Math.max(...under.map((b) => b.y + b.h));
                }
                return settle([...others, { ...me, x, y }], config.columns, me.id);
            }, true);
        },
        resize(event) {
            const { row, column, gap } = this.unit();
            this.follow(event, (start, me, by, size) => {
                const w = Math.min(config.columns - me.x, Math.max(config.minWidth, Math.round((size.width + by.x + gap) / column)));
                const h = Math.min(config.maxHeight, Math.max(config.minHeight, Math.round((size.height + by.y + gap) / row)));
                // Only wider or narrower: a block that is as high as its content stays so.
                return settle(start.map((block) => (block === me ? { ...me, w, h, fit: me.fit && h === me.h } : block)), config.columns, me.id);
            }, false);
        },
    }));
});
