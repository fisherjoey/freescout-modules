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
