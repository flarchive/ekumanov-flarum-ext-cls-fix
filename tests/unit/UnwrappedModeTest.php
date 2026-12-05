<?php

namespace Ekumanov\ClsFix\Tests\unit;

use Ekumanov\ClsFix\ConfigureFormatter;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Testing\unit\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use s9e\TextFormatter\Configurator;
use s9e\TextFormatter\Renderer;

class UnwrappedModeTest extends TestCase
{
    /** Inputs covering every branch of both templates. */
    private const CORPUS = [
        '<r><IMG src="https://example.com/a.jpg"/></r>',
        '<r><IMG src="https://example.com/a.jpg" width="1200" height="800"/></r>',
        '<r><IMG src="https://example.com/a.jpg" width="32" height="32" alt="🥸" title="t"/></r>',
        '<r><IMG src="https://example.com/a.jpg" width="0" height="0"/></r>',
        '<r><IMG src="https://example.com/a.jpg" width="640"/></r>',
        '<r><IMG src="https://example.com/a.jpg" height="480"/></r>',
        '<r><IMG src="https://example.com/a.jpg" width="abc" height="10"/></r>',
        '<r><IMG src="https://example.com/a.jpg?x=1&amp;y=&quot;2&quot;" alt="&lt;b&gt;&amp;" title="&quot;q&quot;"/></r>',
        '<r><p>text <IMG src="https://example.com/a.jpg" width="10" height="20"/> more<br/><IMG src="https://example.com/b.png"/></p></r>',
        '<r><IMG src=""/></r>',
        '<t>plain text, no image</t>',
    ];

    private static function settings(?string $value): SettingsRepositoryInterface
    {
        return new class($value) implements SettingsRepositoryInterface {
            public function __construct(private ?string $value) {}
            public function all(): array { return $this->value === null ? [] : [ConfigureFormatter::UNWRAPPED_SETTING => $this->value]; }
            public function get(string $key, mixed $default = null): mixed { return $key === ConfigureFormatter::UNWRAPPED_SETTING && $this->value !== null ? $this->value : $default; }
            public function set(string $key, mixed $value): void {}
            public function delete(string $keyLike): void {}
        };
    }

    private static function renderer(callable $configure, string $engine): Renderer
    {
        $config = new Configurator();
        $config->tags->add('IMG');
        $configure($config);
        if ($engine === 'PHP') {
            $config->rendering->setEngine('PHP', sys_get_temp_dir());
        }

        return $config->finalize()['renderer'];
    }

    public static function defaultModeVariants(): array
    {
        $cases = [];
        foreach (['XSLT', 'PHP'] as $engine) {
            $cases["$engine / no settings repository"] = [$engine, null, false];
            $cases["$engine / setting absent"] = [$engine, null, true];
            $cases["$engine / setting '0'"] = [$engine, '0', true];
            $cases["$engine / setting ''"] = [$engine, '', true];
        }

        return $cases;
    }

    /**
     * The guarantee that matters for existing installs: with the setting off
     * (absent, '0' or ''), the output is byte-for-byte what v1.0.4 renders.
     */
    #[Test]
    #[DataProvider('defaultModeVariants')]
    public function default_mode_renders_exactly_like_v1_0_4(string $engine, ?string $value, bool $withRepo): void
    {
        $golden = file_get_contents(__DIR__ . '/../fixtures/wrapped-template-v1.0.4.xsl');
        $v104 = self::renderer(fn (Configurator $c) => $c->tags['IMG']->template = rtrim($golden, "\n"), $engine);
        $current = self::renderer(new ConfigureFormatter($withRepo ? self::settings($value) : null), $engine);

        foreach (self::CORPUS as $xml) {
            $this->assertSame($v104->render($xml), $current->render($xml), "Divergence for input: $xml");
        }
    }

    private function unwrapped(): Renderer
    {
        return self::renderer(new ConfigureFormatter(self::settings('1')), 'PHP');
    }

    #[Test]
    public function unwrapped_known_dimensions_emit_a_bare_img_with_size_attributes(): void
    {
        $html = $this->unwrapped()->render('<r><IMG src="https://example.com/a.jpg" width="1200" height="800" alt="x"/></r>');

        $this->assertSame(
            '<img loading="lazy" src="https://example.com/a.jpg" class="cls-img cls-img--bare" alt="x" width="1200" height="800">',
            $html
        );
    }

    #[Test]
    public function unwrapped_unknown_dimensions_are_pending_and_flagged_for_reporting(): void
    {
        $html = $this->unwrapped()->render('<r><IMG src="https://example.com/a.jpg"/></r>');

        $this->assertSame(
            '<img loading="lazy" src="https://example.com/a.jpg" class="cls-img cls-img--bare cls-img--pending" data-cls-needs-dims="1">',
            $html
        );
    }

    #[Test]
    public function unwrapped_mode_never_emits_a_wrapper_or_inline_style(): void
    {
        $r = $this->unwrapped();
        foreach (self::CORPUS as $xml) {
            $html = $r->render($xml);
            $this->assertStringNotContainsString('cls-img-wrap', $html, $xml);
            $this->assertStringNotContainsString('<span', $html, $xml);
            $this->assertStringNotContainsString('style=', $html, $xml);
        }
    }

    #[Test]
    public function unwrapped_images_stay_direct_siblings_inside_the_paragraph(): void
    {
        $html = $this->unwrapped()->render(
            '<r><p><IMG src="https://example.com/a.jpg" width="10" height="20"/><br/><IMG src="https://example.com/b.png"/></p></r>'
        );

        $this->assertMatchesRegularExpression('#^<p><img [^>]+><br><img [^>]+></p>$#', $html);
    }

    #[Test]
    public function unwrapped_partial_or_zero_dimensions_count_as_unknown(): void
    {
        $r = $this->unwrapped();
        foreach (['width="640"', 'height="480"', 'width="0" height="0"', 'width="0" height="5"'] as $attrs) {
            $html = $r->render("<r><IMG src=\"https://example.com/a.jpg\" $attrs/></r>");
            $this->assertStringContainsString('cls-img--pending', $html, $attrs);
            $this->assertStringContainsString('data-cls-needs-dims="1"', $html, $attrs);
        }
    }

    #[Test]
    public function unwrapped_attribute_values_are_escaped(): void
    {
        $html = $this->unwrapped()->render(
            '<r><IMG src="https://example.com/a.jpg?x=1&amp;y=&quot;2&quot;" alt="&lt;b&gt;&amp;" title="&quot;q&quot;"/></r>'
        );

        $this->assertStringContainsString('src="https://example.com/a.jpg?x=1&amp;y=&quot;2&quot;"', $html);
        $this->assertStringContainsString('alt="&lt;b&gt;&amp;"', $html);
        $this->assertStringContainsString('title="&quot;q&quot;"', $html);
    }
}
