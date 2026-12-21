<?php

namespace App\Modules\Crm\Models;

use Illuminate\Database\Eloquent\Model;

class MarketingCampaign extends Model
{
    /** Stored for every campaign and greeting: the app records them but sends nothing. */
    public const STATUS_LOGGED = 'logged';

    /** @var list<string> */
    public const CHANNELS = ['whatsapp', 'sms', 'email'];

    /** @var list<string> Occasions offered on the CRM page. */
    public const OCCASIONS = ['birthday', 'anniversary', 'akshaya_tritiya', 'dhanteras', 'diwali', 'collection', 'loyalty'];

    /** @var list<string> Audiences offered on the CRM page. */
    public const TARGET_GROUPS = [
        'birthday_today', 'birthday_7days', 'birthday_15days', 'birthday_30days', 'birthday_month',
        'anniversary_today', 'anniversary_7days', 'anniversary_15days', 'anniversary_30days', 'anniversary_month',
        'all', 'vip', 'gold', 'silver',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime'];
    }
}
