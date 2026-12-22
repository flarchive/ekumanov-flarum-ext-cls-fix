import settleInFrame from './util/settleInFrame';

/**
 * When a page of earlier posts arrives, the posts above the reader change
 * height, and core scrolls by the difference to keep the reader in place. It
 * does so from the network callback, and while a finger is on the screen or the
 * page still has momentum, iOS Safari throws away a scroll position that was
 * set outside an animation frame: the next frame is painted at the old position,
 * and the reader is thrown back up to a page of posts.
 *
 * It got common with Flarum 2.1, which loads the previous page four viewports
 * early (flarum/framework#5645) and not 300px early. Opening a long discussion
 * at its last post and scrolling up a little is enough to load one.
 *
 * The same scroll made in an animation frame lands. So let core's `loadPage` do
 * everything it does, but hand it the arrived posts in a frame. Measured on
 * iOS 27 and reported, with the same finding, as flarum/framework#5759.
 */
export default function extendPostStreamDrawInFrame() {
    flarum.reg.onLoad('core', 'forum/states/PostStreamState', (PostStreamState) => {
        const proto = PostStreamState && PostStreamState.prototype;
        const original = proto && proto.loadPage;

        if (typeof original !== 'function' || typeof proto.loadRange !== 'function') return;

        // Core waits for a frame itself once #5759 is in. Leave it alone then.
        if (/requestAnimationFrame/.test(Function.prototype.toString.call(original))) return;

        proto.loadPage = function (...args) {
            const stream = this;

            // Only the posts `loadPage` asks for: jumps and live updates call
            // `loadRange` too, and don't correct the scroll position after it.
            const state = new Proxy(stream, {
                get: (target, key) => (key === 'loadRange' ? (...range) => settleInFrame(stream.loadRange(...range)) : Reflect.get(target, key)),
            });

            return original.apply(state, args);
        };
    });
}
