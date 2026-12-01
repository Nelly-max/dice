<?php

namespace App\Services\LiquorHub;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which Liquor Hub shops and items a buyer may see (cart shop, delivery location,
 * radius). All of it lives in App\Services\Shop\ShopDiscovery, shared by the four
 * product shops; this class only names Liquor Hub's database, stock type and columns.
 */
class ShopDiscovery extends \App\Services\Shop\ShopDiscovery
{
    protected const CONNECTION = 'liquorhub';

    protected const STOCKABLE = 'liquor_inventory';

    protected const EXTRA_COLUMNS = ['p.alcohol_percentage'];

    /** liquor licence types (business app: App\Support\LiquorLicences::TYPES, those marked as liquor) */
    public const LIQUOR_LICENCES = ['retail', 'wholesale', 'manufacturer', 'distributor'];

    /**
     * A Liquor Hub shop sells online only with a liquor licence Smart Market VERIFIED that has
     * NOT EXPIRED (liquorhub.business_licences; hub: Sales → Businesses → Liquor Hub → Licences).
     * Same rule as the business app (App\Support\LiquorLicences::online) and the hub.
     * Until the licences table exists on this server nothing is filtered.
     */
    protected function sellsOnline(Builder $query): void
    {
        if (!self::licencesReady()) {
            return;
        }

        $query->whereExists(function ($l) {
            $l->select(DB::raw(1))
                ->from('business_licences as lic')
                ->whereColumn('lic.business_account', 'b.account')
                ->whereIn('lic.licence_type', self::LIQUOR_LICENCES)
                ->where('lic.status', 'verified')
                ->whereDate('lic.expires_on', '>=', now()->toDateString());
        });
    }

    private static function licencesReady(): bool
    {
        static $ready = null;

        return $ready ??= (bool) rescue(
            fn () => Schema::connection(static::CONNECTION)->hasTable('business_licences'),
            false,
            false
        );
    }
}
