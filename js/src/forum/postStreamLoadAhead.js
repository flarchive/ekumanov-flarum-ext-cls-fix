import { extend } from 'flarum/common/extend';

/**
 * Core only asks for the next page of posts once the end of the loaded stream
 * comes within 300px of the bottom of the viewport. On a phone that request is
 * still in flight when the site footer scrolls into view, so the arriving posts
 * shove the footer off screen — a single ~0.9 layout shift, which on its own is
 * enough to make the whole page view "poor" for CLS.
 *
 * Asking for the same page four viewports earlier makes the stream grow while
 * everything below it is still off screen, and off-screen movement costs
 * nothing. The same pages are fetched, just sooner; at most the reader stops
 * before reaching a page we already asked for. Reported as flarum/framework#5007.
 *
 * Why four and not less: a reader who flings through a long thread on a slow
 * phone overtakes a short look-ahead and lands on loading placeholders. When
 * that page arrives, every placeholder above the screen grows to its post's
 * real height, and core's `anchorScroll` (which holds the *top of the stream*
 * still, not what is on screen) undoes the browser's own scroll anchoring —
 * the reader is thrown back several posts, a layout shift of up to 1.0. This
 * was caught on a real Android phone (Redmi 9A, Chrome 155). In a fling probe
 * (360x724, 600ms latency) total shift fell from 2.15 to 0.65 on one thread and
 * from 3.1–4.0 to 1.08 on another going from 1.5 to 4 viewports; 6 and 8 gained
 * nothing more. Anchoring to the on-screen post instead was tried and did not
 * help: once the screen is all placeholders, something visible has to move.
 *
 * Core fixed this upstream in flarum/framework#5645 (Flarum 2.1): it looks four
 * viewports ahead too, but only in the direction the reader scrolls, not while
 * a jump is settling, and not when the load would unload posts near the
 * screen. Our unconditional call would get around both guards, so on a core
 * that has the fix we stand down. `startAfterLoadingNext` arrived with #5645
 * and is how we tell.
 */
const LOOK_AHEAD_VIEWPORTS = 4;

export default function extendPostStreamLoadAhead() {
    // PostStream is lazy-loaded, so extend it by module path rather than by import.
    extend('flarum/forum/components/PostStream', 'loadPostsIfNeeded', function () {
        const stream = this.stream;

        if (!stream || typeof stream.startAfterLoadingNext === 'function') return;
        if (stream.paused || stream.pagesLoading) return;
        if (typeof stream.count !== 'function' || stream.visibleEnd >= stream.count()) return;

        const last = this.element && this.element.querySelector('.PostStream-item[data-index="' + (stream.visibleEnd - 1) + '"]');
        if (!last) return;

        const lookAhead = Math.max(300, window.innerHeight * LOOK_AHEAD_VIEWPORTS);

        if (last.getBoundingClientRect().bottom < window.innerHeight + lookAhead) {
            stream.loadNext();
        }
    });
}
