# SubscriptionPro Module Guide

Every module lives in its own folder inside `includes/modules/`.

## Minimum structure

```text
includes/
  modules/
    cache/
      class-cache-module.php
      module.json
```

## module.json example

```json
{
  "id": "cache",
  "name": "Cache",
  "description": "Example cache module.",
  "class": "SubscriptionPro\\modules\\cache\\CacheModule",
  "priority": 20,
  "enabled": true
}
```

## PHP class example

```php
<?php

namespace SubscriptionPro\modules\cache;

use SubscriptionPro\modules\core\AbstractModule;

class CacheModule extends AbstractModule {

    public function get_id(): string {
        return 'cache';
    }

    public function boot(): void {
        $this->add_admin_page(
            [
                'menu_title' => __( 'Cache', 'subscriptionpro' ),
                'page_title' => __( 'Cache', 'subscriptionpro' ),
                'menu_slug'  => 'subscriptionpro-cache',
                'callback'   => [ $this, 'render_admin_page' ],
                'position'   => 20,
            ]
        );
    }

    public function render_admin_page(): void {
        echo '<div class="wrap"><h1>' . esc_html__( 'Cache', 'subscriptionpro' ) . '</h1></div>';
    }
}
```

## Integration points

- Modules are auto-discovered from `module.json`.
- Modules are auto-booted when enabled.
- Admin pages can be registered through `subscriptionpro/admin_pages`.
- Dashboard cards can be registered through `subscriptionpro/dashboard_cards`.
- Shared lifecycle hooks are available through `subscriptionpro/init`, `subscriptionpro/modules/before_boot`, and `subscriptionpro/modules/after_boot`.
- See `includes/modules/workspace/` for a working example that adds its own submenu page.
