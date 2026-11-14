<?php

namespace Ekumanov\ClsFix\Listener;

use Ekumanov\ClsFix\ConfigureFormatter;
use Flarum\Formatter\Formatter;
use Flarum\Settings\Event\Saved;

/**
 * The IMG template is chosen when the formatter is compiled, so toggling the
 * unwrapped-images setting only takes effect once the compiled formatter is
 * rebuilt. Do that here, in the admin's save request, instead of leaving the
 * recompile to whichever visitor renders a post next.
 */
class RebuildFormatterOnToggle
{
    public function __construct(private readonly Formatter $formatter) {}

    public function handle(Saved $event): void
    {
        if (! array_key_exists(ConfigureFormatter::UNWRAPPED_SETTING, $event->settings)) {
            return;
        }

        $this->formatter->flush();
        $this->formatter->warm();
    }
}
