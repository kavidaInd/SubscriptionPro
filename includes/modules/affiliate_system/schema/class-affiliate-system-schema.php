<?php
/**
 * Affiliate system schema registry.
 *
 * @package SubscriptionPro
 */

namespace SubscriptionPro\modules\affiliate_system\schema;

use SubscriptionPro\modules\affiliate_system\db\AffiliateClicksTable;
use SubscriptionPro\modules\affiliate_system\db\AffiliatePayoutsTable;
use SubscriptionPro\modules\affiliate_system\db\AffiliateReferralsTable;
use SubscriptionPro\modules\affiliate_system\db\AffiliatesTable;
use SubscriptionPro\modules\core\AbstractModuleSchema;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AffiliateSystemSchema extends AbstractModuleSchema {

    public function get_module_id(): string {
        return 'affiliate_system';
    }

    public function get_schemas(): array {
        $tables = [
            new AffiliatesTable(),
            new AffiliateClicksTable(),
            new AffiliateReferralsTable(),
            new AffiliatePayoutsTable(),
        ];
        $schemas = [];

        foreach ( $tables as $table ) {
            $schemas[ $table->get_table_name() ] = $table->get_create_sql();
        }

        return $schemas;
    }

    public function get_table_map(): array {
        return [
            'affiliates'          => AffiliatesTable::class,
            'affiliate_clicks'    => AffiliateClicksTable::class,
            'affiliate_referrals' => AffiliateReferralsTable::class,
            'affiliate_payouts'   => AffiliatePayoutsTable::class,
        ];
    }
}
