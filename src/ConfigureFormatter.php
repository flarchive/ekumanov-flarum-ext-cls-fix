<?php

namespace Ekumanov\ClsFix;

use Flarum\Settings\SettingsRepositoryInterface;
use s9e\TextFormatter\Configurator;

class ConfigureFormatter
{
    /**
     * Opt-in "unwrapped images" mode. OFF by default: the default output is
     * the wrapper markup exactly as shipped in v1.0.4 (pinned by a golden
     * test against tests/fixtures/wrapped-template-v1.0.4.xsl).
     */
    public const UNWRAPPED_SETTING = 'ekumanov-cls-fix.unwrapped_images';

    public function __construct(private readonly ?SettingsRepositoryInterface $settings = null) {}

    public function __invoke(Configurator $config): void
    {
        if (! isset($config->tags['IMG'])) {
            return;
        }

        if ($this->settings !== null && (bool) $this->settings->get(self::UNWRAPPED_SETTING)) {
            $config->tags['IMG']->template = self::UNWRAPPED_TEMPLATE;

            return;
        }

        // Wraps every inline image in a placeholder <span> with a reserved
        // aspect ratio. Three sources of truth, in priority order:
        //   1. @width and @height attrs present (BBCode-supplied OR injected by
        //      InjectImageDimensions from the cache) → exact ratio, zero CLS.
        //   2. Otherwise → 16/9 default placeholder + data-cls-needs-dims="1"
        //      flag so the client JS reports natural dims to the server after
        //      the image loads. Subsequent visitors hit case 1.
        $config->tags['IMG']->template = <<<'XSL'
<span class="cls-img-wrap">
    <xsl:attribute name="style">
        <xsl:choose>
            <xsl:when test="@width and @height and number(@width) &gt; 0 and number(@height) &gt; 0">aspect-ratio: <xsl:value-of select="@width"/> / <xsl:value-of select="@height"/>; --cls-img-natural-width: <xsl:value-of select="@width"/>px;</xsl:when>
            <xsl:otherwise>aspect-ratio: var(--cls-img-ratio, 16 / 9);</xsl:otherwise>
        </xsl:choose>
    </xsl:attribute>
    <xsl:if test="not(@width) or not(@height) or number(@width) = 0 or number(@height) = 0">
        <xsl:attribute name="data-cls-needs-dims">1</xsl:attribute>
    </xsl:if>
    <img class="cls-img" loading="lazy">
        <xsl:attribute name="src"><xsl:value-of select="@src"/></xsl:attribute>
        <xsl:if test="@alt">
            <xsl:attribute name="alt"><xsl:value-of select="@alt"/></xsl:attribute>
        </xsl:if>
        <xsl:if test="@title">
            <xsl:attribute name="title"><xsl:value-of select="@title"/></xsl:attribute>
        </xsl:if>
        <xsl:if test="@width and number(@width) &gt; 0">
            <xsl:attribute name="width"><xsl:value-of select="@width"/></xsl:attribute>
        </xsl:if>
        <xsl:if test="@height and number(@height) &gt; 0">
            <xsl:attribute name="height"><xsl:value-of select="@height"/></xsl:attribute>
        </xsl:if>
    </img>
</span>
XSL;
    }

    /**
     * Unwrapped mode: a bare <img>, no wrapper element, so lightbox/gallery
     * extensions that wrap or group images (e.g. flectar/flarum-fancybox) see
     * the image as a direct child of the post's paragraph.
     *
     *   - Known dims: width/height attributes only. Browsers map them to
     *     `aspect-ratio: auto w / h`, which reserves the box before load and
     *     still yields to the real ratio once the image arrives. With CSS
     *     `max-width: 100%; height: auto` the image never upscales.
     *   - Unknown dims: class cls-img--pending (CSS: full column width at
     *     16/9) + data-cls-needs-dims="1". An unloaded <img> with no size
     *     ignores aspect-ratio and collapses to 0×0, so the explicit width is
     *     what reserves the box. JS removes the class on load and reports
     *     the natural dims.
     */
    private const UNWRAPPED_TEMPLATE = <<<'XSL'
<img loading="lazy">
    <xsl:attribute name="class">
        <xsl:choose>
            <xsl:when test="@width and @height and number(@width) &gt; 0 and number(@height) &gt; 0">cls-img cls-img--bare</xsl:when>
            <xsl:otherwise>cls-img cls-img--bare cls-img--pending</xsl:otherwise>
        </xsl:choose>
    </xsl:attribute>
    <xsl:if test="not(@width) or not(@height) or number(@width) = 0 or number(@height) = 0">
        <xsl:attribute name="data-cls-needs-dims">1</xsl:attribute>
    </xsl:if>
    <xsl:attribute name="src"><xsl:value-of select="@src"/></xsl:attribute>
    <xsl:if test="@alt">
        <xsl:attribute name="alt"><xsl:value-of select="@alt"/></xsl:attribute>
    </xsl:if>
    <xsl:if test="@title">
        <xsl:attribute name="title"><xsl:value-of select="@title"/></xsl:attribute>
    </xsl:if>
    <xsl:if test="@width and number(@width) &gt; 0">
        <xsl:attribute name="width"><xsl:value-of select="@width"/></xsl:attribute>
    </xsl:if>
    <xsl:if test="@height and number(@height) &gt; 0">
        <xsl:attribute name="height"><xsl:value-of select="@height"/></xsl:attribute>
    </xsl:if>
</img>
XSL;
}
