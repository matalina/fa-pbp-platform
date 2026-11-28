<?php

namespace App\Wiki;

/**
 * Starting points for a new page: a few suggested blocks dropped into
 * the editor. Nothing in a template is required, locked or checked;
 * editors keep, change, reorder or delete any of it.
 */
class Templates
{
    public const BIO = 'bio';

    /**
     * @return array<string, array{label: string, description: string, html: string, pastLife?: bool}>
     */
    public static function wiki(): array
    {
        return [
            'blank' => [
                'label' => 'Blank page',
                'description' => 'Start from nothing.',
                'html' => '<p></p>',
            ],
            'setting' => [
                'label' => 'Setting page',
                'description' => 'A cover image, then headings.',
                'html' => '<div data-type="cover"></div><p></p><h2>History</h2><p></p><h2>Today</h2><p></p>',
            ],
            'bestiary' => [
                'label' => 'Bestiary entry',
                'description' => 'Quick facts, then Lore, General attributes and Weakness.',
                'html' => self::facts(['Other names', 'Aggression', 'Origin', 'Weakness', 'Source'])
                    .'<h2>Lore</h2><p></p><h2>General attributes</h2><p></p><h2>Weakness</h2><p></p>',
            ],
            'past-life' => [
                'label' => 'Past life',
                'description' => 'Quick facts for the Age and a few headings. Set “Past life of” in the page settings.',
                'html' => self::facts(['Age', 'Also known as', 'Channeler'])
                    .'<h2>Life</h2><p></p><h2>Talents</h2><p></p><h2>Death</h2><p></p>',
                'pastLife' => true,
            ],
        ];
    }

    /**
     * A new bio page: suggested sections for keeping a character current.
     */
    public static function bio(): string
    {
        $html = '<p></p>';

        foreach (['Current circumstances', 'Relationships', 'Affiliations', 'Abilities', 'Residence', 'Titles', 'Whereabouts'] as $heading) {
            $html .= "<h2>{$heading}</h2><p></p>";
        }

        return $html;
    }

    /**
     * @param  list<string>  $labels
     */
    private static function facts(array $labels): string
    {
        $rows = implode('', array_map(fn (string $label) => '<dt>'.e($label).'</dt><dd></dd>', $labels));

        return '<div data-type="quick-facts"><dl>'.$rows.'</dl></div>';
    }
}
