import app from 'flarum/admin/app';
import Alert from 'flarum/common/components/Alert';

const SETTING = 'ekumanov-cls-fix.unwrapped_images';

/**
 * Lightbox/gallery extensions known to need unwrapped images, keyed by
 * extension id, with the translation key of the hint shown when one of them is
 * enabled and the setting is off.
 */
const KNOWN_GALLERY_EXTENSIONS = {
    'flectar-fancybox': 'ekumanov-cls-fix.admin.settings.gallery_hint_fancybox',
    'datitisev-post-galleries': 'ekumanov-cls-fix.admin.settings.gallery_hint_post_galleries',
};

function enabledExtensions() {
    try {
        return JSON.parse(app.data.settings.extensions_enabled || '[]');
    } catch (e) {
        return [];
    }
}

function isOn(value) {
    return value === true || value === 1 || value === '1';
}

app.initializers.add('ekumanov/flarum-ext-cls-fix', () => {
    app.registry
        .for('ekumanov-cls-fix')
        .registerSetting(function () {
            if (isOn(this.setting(SETTING)())) return null;

            const enabled = enabledExtensions();
            const hints = Object.keys(KNOWN_GALLERY_EXTENSIONS)
                .filter((id) => enabled.includes(id))
                .map((id) => {
                    const title = app.data.extensions?.[id]?.extra?.['flarum-extension']?.title || id;

                    return m(Alert, { type: 'warning', dismissible: false, className: 'ClsFix-galleryHint' }, app.translator.trans(KNOWN_GALLERY_EXTENSIONS[id], { extension: title }));
                });

            return hints.length ? m('.Form-group', hints) : null;
        }, 10)
        .registerSetting({
            setting: SETTING,
            type: 'boolean',
            label: app.translator.trans('ekumanov-cls-fix.admin.settings.unwrapped_images_label'),
            help: app.translator.trans('ekumanov-cls-fix.admin.settings.unwrapped_images_help'),
        });
});
