<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Someone who asked for custom software on /custom-software, and how far the talk with them is. */
class CustomRequest extends Model
{
    /** What they can ask for: key => [label, icon]. */
    public const KINDS = [
        'website' => ['Website or online shop', '🌐'],
        'mobile' => ['Mobile app', '📱'],
        'system' => ['System to run my work', '🗂️'],
        'gokatale' => ['Changes or extra parts in Gokatale', '🧩'],
        'connect' => ['Connect systems I already use', '🔗'],
        'other' => ['Something else', '💡'],
    ];

    public const WHEN = [
        'soon' => 'As soon as possible',
        'months' => 'In 1 to 3 months',
        'later' => 'Later than 3 months',
        'unsure' => 'Not sure yet',
    ];

    /** Steps in the super admin panel, in order. */
    public const STATUSES = [
        'new' => 'New',
        'talking' => 'Talking',
        'quoted' => 'Price sent',
        'won' => 'Agreed',
        'closed' => 'Closed',
    ];

    protected $table = 'gk_custom_requests';

    protected $guarded = ['id'];

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind][0] ?? 'Something else';
    }
}
