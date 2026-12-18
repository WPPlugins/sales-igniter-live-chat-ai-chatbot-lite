<?php

declare(strict_types=1);

namespace Silc\Vendor\SalesIgniter\ConversationCore\Domain;

/** Kinds of contact identity. Values are normalised; token-like values are stored hashed. */
enum IdentityKind: string
{
    case Email = 'email';
    case WpUser = 'wp_user';
    case ShopifyStaff = 'shopify_staff';
    case ShopifyShop = 'shopify_shop';
    /** A storefront customer signed in to a Shopify shop: `<shop_id>:<customer_id>` (0.3, the app proxy's signed id). */
    case ShopifyCustomer = 'shopify_customer';
    /** A customer signed in to a Magento store: `<website_id>:<customer_id>` (0.3). */
    case MagentoCustomer = 'magento_customer';
    case External = 'external';
}
