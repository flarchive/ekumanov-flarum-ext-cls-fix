/**
 * Pass a promise's outcome on from inside an animation frame, so that whatever
 * is chained to it runs there too.
 *
 * A frame callback stays registered while we wait, instead of being requested
 * once the promise settles: callbacks run in the order they were registered, so
 * ours comes before a Mithril redraw that was queued in the meantime.
 *
 * In a hidden tab no frames run, so the outcome waits until the tab is shown.
 *
 * @template T
 * @param {Promise<T>} promise
 * @returns {Promise<T>}
 */
export default function settleInFrame(promise) {
    return new Promise((resolve, reject) => {
        let settle = null;

        promise.then(
            (value) => (settle = () => resolve(value)),
            (error) => (settle = () => reject(error))
        );

        const check = () => (settle ? settle() : requestAnimationFrame(check));

        requestAnimationFrame(check);
    });
}
