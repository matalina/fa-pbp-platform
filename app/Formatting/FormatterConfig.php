<?php

namespace App\Formatting;

use s9e\TextFormatter\Configurator;
use s9e\TextFormatter\Configurator\Items\AttributeFilters\RegexpFilter;

/**
 * The BBCode (and, for new posts, Markdown) that posts are written in.
 *
 * Two flavours share one set of BBCodes:
 *   - mybb: imported posts. BBCode only, so the 23,609 old posts display
 *     as they did on MyBB (no Markdown surprises from old text).
 *   - mixed: new posts. BBCode and Markdown together.
 *
 * The codes are today's standard MyBB ones plus spoilers, YouTube videos
 * and the character tags. MyBB's four custom table codes are left out.
 * s9e/TextFormatter (MIT) escapes everything else, so no HTML gets through.
 */
class FormatterConfig
{
    /**
     * Bump when the configuration below changes, so cached parsers and the
     * preview script are rebuilt.
     */
    public const VERSION = 2;

    public const FLAVOURS = ['mybb', 'mixed', 'chat'];

    /**
     * Chat is BBCode and Markdown for short messages: bold, italic, links,
     * spoilers, colours, mentions and the character tags. Block layout,
     * images, videos and files stay as typed (Formatter disables them).
     */
    public const CHAT_DISABLED = [
        'IMG', 'VIDEO', 'YOUTUBE', 'LIST', 'LI', '*', 'QUOTE', 'HR', 'SIZE', 'ALIGN', 'FONT', 'PHP', 'CODE',
        'ATTACHMENT', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6',
    ];

    /** MyBB's named sizes, plus point sizes 1 to 50 as MyBB allows. */
    private const SIZE = '/^(?:xx-small|x-small|small|medium|large|x-large|xx-large|[1-9]|[1-4][0-9]|50)$/i';

    /** YouTube video ids in the address forms people paste. */
    public const YOUTUBE_ID = '(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:[^\s\[\]]*?&(?:amp;)?)?v=|embed/|shorts/|live/|v/)|youtu\.be/)(?<id>[-\w]{11})';

    public function build(string $flavour): Configurator
    {
        $configurator = new Configurator;
        $configurator->rootRules->enableAutoLineBreaks();
        $configurator->urlConfig->allowScheme('https');
        $configurator->urlConfig->allowScheme('http');
        $configurator->urlConfig->allowScheme('mailto');

        $this->standardCodes($configurator);
        $this->characterTags($configurator);
        $this->videos($configurator);
        $this->mentions($configurator);

        $configurator->plugins->load('Autolink');

        if ($flavour === 'mixed' || $flavour === 'chat') {
            $configurator->plugins->load('Litedown');
        }

        return $configurator;
    }

    private function standardCodes(Configurator $configurator): void
    {
        $bbcodes = $configurator->BBCodes;

        foreach (['B', 'I', 'U', 'S', 'COLOR', 'FONT', 'URL', 'EMAIL', 'HR', 'LIST', '*', 'CODE'] as $name) {
            $bbcodes->addFromRepository($name);
        }

        $bbcodes->addCustom(
            '[SIZE={REGEXP='.self::SIZE.'}]{TEXT}[/SIZE]',
            '<span><xsl:attribute name="style">font-size:<xsl:value-of select="@size"/><xsl:if test="translate(@size,\'0123456789\',\'\')=\'\'">pt</xsl:if></xsl:attribute><xsl:apply-templates/></span>',
        );

        $bbcodes->addCustom(
            '[ALIGN={CHOICE=left,center,right,justify;caseSensitive=false}]{TEXT}[/ALIGN]',
            '<div style="text-align:{@align}"><xsl:apply-templates/></div>',
        );

        // MyBB: [img]address[/img] and [img=200x150]address[/img].
        $bbcodes->addCustom(
            '[IMG={PARSE=/^(?<width>\d{1,4})x(?<height>\d{1,4})$/} src={URL;useContent} width={UINT;optional} height={UINT;optional}]',
            '<img class="fa-img" src="{@src}" alt="" loading="lazy"><xsl:if test="@width"><xsl:attribute name="width"><xsl:value-of select="@width"/></xsl:attribute></xsl:if><xsl:if test="@height"><xsl:attribute name="height"><xsl:value-of select="@height"/></xsl:attribute></xsl:if></img>',
        );

        // MyBB quotes: [quote], [quote=Name], [quote='Name' pid='12' dateline='1500000000'].
        $bbcodes->addCustom(
            '[QUOTE={TEXT1;optional} pid={UINT;optional} dateline={UINT;optional}]{TEXT2}[/QUOTE]',
            '<blockquote class="fa-quote"><xsl:if test="@quote"><cite><xsl:choose><xsl:when test="@pid"><a href="/forums/p/{@pid}"><xsl:value-of select="@quote"/> wrote:</a></xsl:when><xsl:otherwise><xsl:value-of select="@quote"/> wrote:</xsl:otherwise></xsl:choose></cite></xsl:if><div><xsl:apply-templates/></div></blockquote>',
        );

        $bbcodes->addCustom(
            '[SPOILER={TEXT1;optional}]{TEXT2}[/SPOILER]',
            '<details class="fa-spoiler"><summary><xsl:choose><xsl:when test="@spoiler"><xsl:value-of select="@spoiler"/></xsl:when><xsl:otherwise>Spoiler</xsl:otherwise></xsl:choose></summary><div><xsl:apply-templates/></div></details>',
        );

        $bbcodes->addCustom('[PHP]{TEXT}[/PHP]', '<pre><code><xsl:apply-templates/></code></pre>');

        // [attachment=42]: a file from the uploads library, filled in when rendered.
        $bbcodes->addCustom('[ATTACHMENT={UINT}]', '<span class="fa-attachment" data-fa-upload="{@attachment}"></span>');
    }

    /**
     * [speech], [text] and [letter] colour what's inside with the posting
     * character's speech colour, or another character's ([speech=Name] or
     * [speech=42]). [scroll] is a terminal panel with the poster's name or
     * a free-text handle in their (dark-mode) colour.
     *
     * The colours are filled in after rendering, for both light and dark
     * mode, from data-fa-char: a character id, "" for whoever posted, or 0
     * for an unknown name.
     */
    private function characterTags(Configurator $configurator): void
    {
        $bbcodes = $configurator->BBCodes;
        $resolve = fn (string $tag) => $configurator->tags[$tag]->filterChain
            ->prepend([CharacterTags::class, 'resolve'])
            ->resetParameters()
            ->addParameterByName('tag')
            ->setJS('function(tag){return true}');

        foreach (['SPEECH' => 'fa-speech', 'TEXT' => 'fa-text', 'LETTER' => 'fa-letter'] as $name => $class) {
            $attribute = strtolower($name);
            $bbcodes->addCustom(
                "[{$name}={TEXT1;optional} char={INT;optional}]{TEXT2}[/{$name}]",
                "<span class=\"fa-ct {$class}\" data-fa-char=\"{@char}\" data-fa-who=\"{@{$attribute}}\"><xsl:apply-templates/></span>",
            );
            $resolve($name);
        }

        $bbcodes->addCustom(
            '[SCROLL={TEXT1;optional} handle={TEXT2;optional} char={INT;optional}]{TEXT3}[/SCROLL]',
            '<div class="fa-scroll"><div class="fa-scroll-head"><span class="fa-scroll-who" data-fa-char="{@char}" data-fa-who="{@scroll}"><xsl:value-of select="@handle"/></span></div><div class="fa-scroll-body"><xsl:apply-templates/></div></div>',
        );
        $resolve('SCROLL');
    }

    /**
     * @mentions, saved by id: @"Name"#c42 (a character) or @"Name"#a7 (an
     * account). The page shows the current name, linked (PostFormatter);
     * the name typed here is only a fallback. See App\Mentions\Mentions.
     */
    private function mentions(Configurator $configurator): void
    {
        $tag = $configurator->tags->add('MENTION');
        $tag->attributes->add('name');
        $tag->attributes->add('kind')->filterChain->append(new RegexpFilter('/^[ac]$/'));
        $tag->attributes->add('id')->filterChain->append('#uint');
        $tag->template = '<a class="fa-mention" href="/mentions/{@kind}/{@id}" data-fa-mention="{@kind}{@id}">@<xsl:value-of select="@name"/></a>';

        $configurator->Preg->match('/@"(?<name>[^"\n]{1,80})"#(?<kind>[ac])(?<id>\d{1,10})/', 'MENTION');
    }

    /**
     * MyBB's [video=youtube]address[/video], and a YouTube address alone on
     * its own line. Both show a placeholder; the privacy-enhanced player
     * only loads once the reader selects play.
     */
    private function videos(Configurator $configurator): void
    {
        $player = '<div class="fa-video" data-fa-youtube="{@id}"><button type="button" class="fa-video-play"><span class="fa-video-label">Play video</span><span class="fa-video-note">Loads from YouTube</span></button></div>';

        $configurator->BBCodes->addCustom(
            '[VIDEO={SIMPLETEXT;optional} url={URL;useContent} id={IDENTIFIER;optional}]',
            '<xsl:choose><xsl:when test="@id">'.$player.'</xsl:when><xsl:otherwise><a href="{@url}"><xsl:value-of select="@url"/></a></xsl:otherwise></xsl:choose>',
        );
        $configurator->tags['VIDEO']->attributePreprocessors->add('url', '#'.self::YOUTUBE_ID.'#i');

        $youtube = $configurator->tags->add('YOUTUBE');
        $youtube->attributes->add('id')->filterChain->append('#identifier');
        $youtube->template = $player;

        $configurator->Preg->match(
            '#^[ \t]*(?:https?://)?(?:www\.|m\.)?'.self::YOUTUBE_ID.'[^\s\[\]<>]*[ \t]*$#im',
            'YOUTUBE',
        );
    }
}
