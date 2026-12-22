import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';

/**
 * A long discussion opened at its end has only its last few posts loaded, and
 * core asks for the ones before them on the first scroll up. Adding them moves
 * everything on the page, twice (placeholders, then the posts), just as the
 * reader's finger starts to move, and a phone drops frames over it.
 *
 * So ask for them once the page has been left alone for a moment. It is the
 * page core would load anyway on that scroll, only sooner; the cost is a
 * request that a reader who never scrolls up didn't need. Hence only at the end
 * of a discussion, where up is the only way to go, and only on touch screens.
 */
const LEFT_ALONE_FOR = 1000;

// Core loads a page once the reader, scrolling, is within four viewports of it
// (flarum/framework#5645). Two more cover a reader who gets there in a moment.
const WITHIN_VIEWPORTS = 6;

export default function extendPostStreamLoadBehind() {
    if (!('ontouchstart' in window)) return;

    // PostStream is lazy-loaded, so extend it by module path rather than by import.
    extend('flarum/forum/components/PostStream', 'beginSettling', function () {
        const target = this.settlingTarget;

        // Core holds the post in place until the reader does something, so while
        // it still holds this one, nobody has touched the page.
        const leftAlone = () => this.settling && this.settlingTarget === target && !document.hidden;

        setTimeout(() => leftAlone() && loadBehind(this, leftAlone), LEFT_ALONE_FOR);
    });
}

/**
 * Fetch the posts first, and have core add them once they are here. Core's own
 * load adds placeholders before it asks, and if the request fails it shows an
 * error and never asks for those posts again. That is fair after a scroll, but
 * not when the reader did nothing.
 */
function loadBehind(postStream, leftAlone) {
    const { stream } = postStream;

    if (!shouldLoad(postStream)) return;

    const ids = stream.discussion
        .postIds()
        .slice(Math.max(0, stream.visibleStart - stream.constructor.loadCount), stream.visibleStart)
        .filter((id) => !stream.loadedPost(id));

    const fetched = ids.length ? app.store.find('posts', ids, {}, { errorHandler: () => {} }) : Promise.resolve();

    fetched.then(
        (posts = []) => {
            // As core does after its own load, or it asks for some of them again.
            posts.forEach((post) => stream.constructor.completeness?.set(post, true));

            if (leftAlone() && shouldLoad(postStream)) stream.loadPrevious();
        },
        () => {} // Core asks again when the reader scrolls up.
    );
}

function shouldLoad({ stream, element }) {
    // Before #5645 core only loads near the edge, not on the first scroll.
    if (typeof stream.endAfterLoadingPrevious !== 'function') return false;

    if (stream.paused || stream.pagesLoading || stream.visibleStart <= 0 || stream.visibleEnd < stream.count()) return false;

    // Never unload posts for this.
    if (stream.endAfterLoadingPrevious() !== stream.visibleEnd) return false;

    const first = element.querySelector(`.PostStream-item[data-index="${stream.visibleStart}"]`);

    return !!first && first.getBoundingClientRect().top >= -WITHIN_VIEWPORTS * window.innerHeight;
}
