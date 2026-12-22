<?php

namespace Ekumanov\ClsFix;

use Flarum\Extend;
use Flarum\Settings\Event\Saved;

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__ . '/js/dist/forum.js')
        ->css(__DIR__ . '/resources/less/forum.less'),

    (new Extend\Frontend('admin'))
        ->js(__DIR__ . '/js/dist/admin.js'),

    new Extend\Locales(__DIR__ . '/locale'),

    (new Extend\Settings())
        ->default(ConfigureFormatter::UNWRAPPED_SETTING, false),

    (new Extend\Formatter)
        ->configure(ConfigureFormatter::class)
        ->render(InjectImageDimensions::class),

    (new Extend\Event())
        ->listen(Saved::class, Listener\RebuildFormatterOnToggle::class),

    (new Extend\Routes('api'))
        ->post('/cls-fix/dimensions', 'cls-fix.dimensions.store', ReportDimensionsController::class),
];
