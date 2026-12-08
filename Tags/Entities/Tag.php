<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Modules\Tags\Entities;

use Illuminate\Database\Eloquent\Model;

class Tag extends Model
{
    const MAX_NAME_LENGTH = 50;
    const MAX_PER_CONVERSATION = 20;

    /** Fixed palette: key => background colour. NULL colour means the default grey. */
    public static $colors = [
        'red'    => '#d9534f',
        'orange' => '#e8873a',
        'yellow' => '#c9a227',
        'green'  => '#52ad67',
        'teal'   => '#2a9d8f',
        'blue'   => '#3a7bd5',
        'purple' => '#8e5cc4',
        'pink'   => '#d6539b',
    ];

    const DEFAULT_COLOR = '#9eaab5';

    /**
     * How a chip is drawn for each palette key: a light background, a border
     * and dark text of the same hue. Every pair passes WCAG AA (at least
     * 6:1). The saturated value in $colors stays the tag's colour in JSON
     * and on the colour swatches.
     */
    public static $chip = [
        ''       => ['bg' => '#eef1f4', 'border' => '#c3ccd5', 'text' => '#3f4c59'],
        'red'    => ['bg' => '#fbeaea', 'border' => '#e6aeab', 'text' => '#9b2c29'],
        'orange' => ['bg' => '#fdf0e3', 'border' => '#efc196', 'text' => '#8a4710'],
        'yellow' => ['bg' => '#faf4d9', 'border' => '#e2cf84', 'text' => '#6b560b'],
        'green'  => ['bg' => '#e7f5ea', 'border' => '#a9d6b4', 'text' => '#22622e'],
        'teal'   => ['bg' => '#e2f4f1', 'border' => '#9bd0c8', 'text' => '#195b53'],
        'blue'   => ['bg' => '#e8f0fb', 'border' => '#a8c4ec', 'text' => '#1f4f99'],
        'purple' => ['bg' => '#f2ebfa', 'border' => '#cbb3e8', 'text' => '#5b3291'],
        'pink'   => ['bg' => '#fbe9f3', 'border' => '#eab1d0', 'text' => '#8c2960'],
    ];

    /** Inline style for this tag's chip. Built only from the fixed palette, never from input. */
    public function chipStyle()
    {
        return self::chipStyleFor($this->color);
    }

    public static function chipStyleFor($color)
    {
        $c = self::$chip[isset(self::$chip[(string) $color]) ? (string) $color : ''];
        return 'background-color: ' . $c['bg'] . '; border-color: ' . $c['border'] . '; color: ' . $c['text'] . ';';
    }

    /** Chip styles keyed by the hex value the JSON endpoints return, for the page scripts. */
    public static function chipStylesByHex()
    {
        $out = [self::DEFAULT_COLOR => self::chipStyleFor('')];
        foreach (self::$colors as $key => $hex) {
            $out[$hex] = self::chipStyleFor($key);
        }
        return $out;
    }

    /** Human name of a palette key, for labels. */
    public static function colorLabel($key)
    {
        $labels = [
            '' => __('Grey'), 'red' => __('Red'), 'orange' => __('Orange'), 'yellow' => __('Yellow'),
            'green' => __('Green'), 'teal' => __('Teal'), 'blue' => __('Blue'), 'purple' => __('Purple'), 'pink' => __('Pink'),
        ];
        return $labels[(string) $key] ?? $labels[''];
    }

    protected $table = 'tg_tags';
    protected $fillable = ['name', 'name_key', 'color'];

    /** Background colour as a hex value. Only ever a palette value, never user input. */
    public function hex()
    {
        return self::$colors[$this->color] ?? self::DEFAULT_COLOR;
    }

    /** Link to the search page filtered by this tag. */
    public function searchUrl()
    {
        return route('conversations.search', ['f' => ['tag' => $this->name]]);
    }

    public function conversationsCount()
    {
        return \DB::table('tg_conversation_tag')->where('tag_id', $this->id)->count();
    }

    public static function findByName($name)
    {
        $key = self::key($name);
        if ($key === '') {
            return null;
        }
        return self::where('name_key', $key)->first();
    }

    /** Case-insensitive lookup key for a (normalised) name. */
    public static function key($name)
    {
        return mb_strtolower((string) $name, 'UTF-8');
    }
}
