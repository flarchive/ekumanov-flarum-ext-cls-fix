import { extend, override } from 'flarum/common/extend';

/**
 * After a jump to a post, core holds that post in place for a few seconds: any
 * post that changes height scrolls the page back to it, until the reader takes
 * over. Core tells by a `touchstart`, so it misses a finger that was already on
 * the screen when the hold began, which is easy to do while a discussion opens.
 * The reader then scrolls up slowly and is pulled back down as the earlier
 * posts load above.
 *
 * So let a moving finger end the hold as well, once the jump has settled.
 *
 * With a finger down, iOS can take the page back to where it was a frame after
 * the jump. If the hold ended there and earlier posts loaded, the reader would
 * be left at that old place, so the post has to stay in view for a moment first.
 */
const IN_VIEW_FOR = 150;

export default function extendPostStreamReleaseOnMove() {
    // A finger's moves keep going to the element it first touched. Once the page
    // has redrawn that element away, they no longer reach the window.
    let touched = null;
    window.addEventListener('touchstart', (e) => (touched = e.target), { passive: true, capture: true });

    // PostStream is lazy-loaded, so extend it by module path rather than by import.
    extend('flarum/forum/components/PostStream', 'startSettlingListeners', function () {
        if (typeof this.endSettling !== 'function') return;

        let frame = null;
        let inViewSince = null;

        // Keeps checking after the finger lifts, as the page may still be gliding.
        const check = (now) => {
            if (!targetInView(this)) inViewSince = null;
            else if (inViewSince === null) inViewSince = now;
            else if (now - inViewSince >= IN_VIEW_FOR) return this.endSettling();

            frame = requestAnimationFrame(check);
        };

        const onTouchMove = () => {
            if (frame === null) frame = requestAnimationFrame(check);
        };

        const sources = touched ? [window, touched] : [window];
        sources.forEach((source) => source.addEventListener('touchmove', onTouchMove, { passive: true }));

        this.clsFixStopWatching = () => {
            sources.forEach((source) => source.removeEventListener('touchmove', onTouchMove));
            cancelAnimationFrame(frame);
        };
    });

    // Core calls this whenever the hold ends or a new one replaces it.
    override('flarum/forum/components/PostStream', 'stopSettlingListeners', function (original, ...args) {
        this.clsFixStopWatching?.();
        this.clsFixStopWatching = null;

        return original(...args);
    });
}

/**
 * Whether the post that was jumped to is on screen, or within a screen of it.
 */
function targetInView(postStream) {
    const target = postStream.settlingTarget;
    if (!target || !postStream.element) return true;

    const items = Array.from(postStream.element.querySelectorAll('.PostStream-item[data-index]'));
    const item = target.reply
        ? items[items.length - 1]
        : items.find((el) => ('number' in target ? el.dataset.number === String(target.number) : el.dataset.index === String(target.index)));

    // Nothing to hold in place, so nothing to wait for.
    if (!item) return true;

    const { top, bottom } = item.getBoundingClientRect();

    return bottom > -window.innerHeight && top < window.innerHeight * 2;
}
