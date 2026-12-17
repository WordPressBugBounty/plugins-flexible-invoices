<?php

namespace WPDeskFIVendor\WPDesk\Library\FlexibleInvoicesCore\WooCommerce;

use WC_Order;
use WC_Product_Attribute;
use WPDeskFIVendor\WPDesk\Library\FlexibleInvoicesCore\BlockEditor\BlockTemplate\BlockTemplate;
use WPDeskFIVendor\WPDesk\Library\FlexibleInvoicesCore\Documents\Items\ItemFactory;
use WPDeskFIVendor\WPDesk\Library\FlexibleInvoicesCore\Documents\Items\ShippingItem;
use WPDeskFIVendor\WPDesk\Library\FlexibleInvoicesCore\Documents\Items\WooProductItem;
use WPDeskFIVendor\WPDesk\Library\FlexibleInvoicesCore\Helpers\BlockTemplateEditor;
use WPDeskFIVendor\WPDesk\Library\FlexibleInvoicesCore\Integration\FQIntegration;
use WPDeskFIVendor\WPDesk\Library\FlexibleInvoicesCore\Settings\Settings;
use WPDeskFIVendor\WPDesk\Library\WPDeskOrder\Abstracts\OrderItem;
use WPDeskFIVendor\WPDesk\Library\WPDeskOrder\OrderFormattedData;
use WPDeskFIVendor\WPDeskWCInvoicesVendor\WPDesk\Library\FlexibleInvoicesCore\Integration\FlexibleQuantityIntegration;
use WPDeskFIVendor\WPDesk\Library\WPDeskOrder\Abstracts\ProductOrderItem;
/**
 * Get Order items for document.
 *
 * @package WPDesk\Library\FlexibleInvoicesCore\Abstracts\Items
 */
class OrderItems
{
    const WC_COUPON_ITEM_TYPE = 'coupon';
    /**
     * @var string
     */
    private $unit;
    /**
     * @var Settings
     */
    private $settings;
    /**
     * @var WC_Order
     */
    private $order;
    /**
     * @param WC_Order $order
     */
    public function __construct(WC_Order $order)
    {
        $this->order = $order;
        $this->unit = esc_html_x('item', 'Units Of Measure For Items In Inventory', 'flexible-invoices');
        $this->settings = new Settings();
    }
    /**
     * @param OrderItem $item
     *
     * @return bool
     */
    private function should_skip_item(OrderItem $item): bool
    {
        if ($item->get_type() === self::WC_COUPON_ITEM_TYPE) {
            return \true;
        }
        if ($this->settings->get('woocommerce_zero_product') === 'yes' && $item->get_net_price() === 0.0) {
            return \true;
        }
        /**
         * Filter for skipping an item passed from a WooCommerce order.
         *
         * @param bool      $skip Should skip item?
         * @param OrderItem $item Order item object.
         *
         * @return bool
         */
        return (bool) apply_filters('fi/core/woocommerce/document/item/skip', \false, $item);
    }
    /**
     * @return bool
     */
    private function is_discount_enabled(): bool
    {
        return $this->settings->get('show_discount') === 'yes';
    }
    /**
     * @return array
     */
    public function get_items(): array
    {
        $items = [];
        $order_items = $this->lines_from_order();
        foreach ($order_items as $order_item) {
            if ($this->should_skip_item($order_item)) {
                continue;
            }
            $fq = new FQIntegration($order_item->get_item_object());
            $items_factory = new ItemFactory($order_item->get_type());
            $item = $items_factory->get_item();
            /**
             * Filter item title.
             *
             * @param string    $title      Item title.
             * @param OrderItem $order_item Order item.
             *
             * @return string
             */
            $title = apply_filters('fi/core/woocommerce/document/item/title', $order_item->get_name(), $order_item);
            $tax_rate = $this->get_vat_rate_by_tax_id($order_item->get_tax_id());
            if ($tax_rate['index'] === 0) {
                $tax_rate = $this->calculate_tax_rate_from_amount($order_item);
            }
            if ($this->is_discount_enabled()) {
                $net_price = $order_item->get_net_price() / $order_item->get_qty() + $order_item->get_discount_price();
                $discount = $order_item->get_discount_price() * $order_item->get_qty();
            } else {
                $net_price = $order_item->get_net_price() / $order_item->get_qty();
                $discount = 0.0;
            }
            $net_price_sum = $order_item->get_net_price();
            $item->set_name($title)->set_net_price($net_price)->set_net_price_sum($net_price_sum)->set_discount($discount)->set_gross_price($order_item->get_gross_price())->set_vat_rate($tax_rate['rate'] ?? 0)->set_vat_rate_name($tax_rate['name'] ?? 'VAT')->set_vat_type_index($tax_rate['index'] ?? '')->set_vat_sum($order_item->get_vat_price())->set_qty($order_item->get_qty())->set_unit($fq->get_item_unit($this->unit))->set_meta($order_item->get_meta_data())->set_item_type($this->get_item_type($order_item));
            if (is_a($item, ShippingItem::class)) {
                $item->set_wc_order_item_id($order_item->get_item_id())->set_wc_item_type('shipping');
            }
            if (is_a($item, WooProductItem::class)) {
                if ($this->should_use_sku()) {
                    $item->set_sku($this->get_sku($order_item));
                    // @phpstan-ignore-line
                }
                $item->set_wc_order_item_id($order_item->get_item_id())->set_wc_product_id($order_item->get_product_id())->set_product_attributes($this->get_product_attributes($order_item->get_product_id()));
                $show_meta = $this->settings->get('woocommerce_add_variant_info') === 'yes';
                /**
                 * Filter for show meta data keys & values after title.
                 *
                 * @param bool $show_meta Should show meta?
                 *
                 * @return bool
                 */
                $show_meta_in_title = apply_filters('fi/core/woocommerce/document/item/show_meta', $show_meta);
                if ($show_meta_in_title) {
                    $variation_data = $this->get_variation_info($order_item->get_meta_data());
                    $item->set_name($order_item->get_name() . $variation_data);
                }
            }
            /**
             * Filters order item.
             *
             * @param array    $item  Item data.
             * @param WC_Order $order Order.
             *
             * @return bool
             */
            $items[] = apply_filters('fi/core/order/data/product', $item->get(), $this->order);
        }
        return $items;
    }
    /**
     * WooCommerce lines the invoice items are built from.
     *
     * @return OrderItem[]
     */
    protected function lines_from_order(): array
    {
        return (new OrderFormattedData($this->order))->get_order_items()->get_items();
    }
    private function should_use_sku(): bool
    {
        if (BlockTemplateEditor::is_block_template_editor_active()) {
            return (new BlockTemplate())->is_sku_enabled();
        }
        return $this->settings->get('woocommerce_get_sku') === 'yes';
    }
    private function get_sku(ProductOrderItem $item): string
    {
        $sku = $item->get_sku();
        $variation_id = $item->get_variation_id();
        // Only for product variation
        if (!empty($variation_id)) {
            $variation = wc_get_product($variation_id);
            $variation_sku = $variation->get_sku();
            if (!empty($variation_sku)) {
                $sku = $variation_sku;
            }
        }
        return \is_string($sku) ? $sku : '';
    }
    /**
     * @return array
     */
    private function get_vat_types(): array
    {
        $rates = [];
        $invoices_tax = get_option('inspire_invoices_tax', []);
        $index = 0;
        foreach ($invoices_tax as $tax) {
            if (empty($tax['rate']) || empty($tax['name'])) {
                continue;
            }
            $rates[] = ['index' => $index, 'rate' => $tax['rate'], 'name' => $tax['name']];
            ++$index;
        }
        /**
         * Filters vat types.
         *
         * @param array $rates Array of rares.
         *
         * @return array
         *
         * @since 1.3.0
         */
        return (array) apply_filters('inspire_invoices_vat_types', $rates);
    }
    /**
     * @param $tax_id
     *
     * @return array
     */
    private function get_vat_rate_by_tax_id($tax_id): array
    {
        $vat_types = $this->get_vat_types();
        foreach ($vat_types as $vat_type) {
            $index = $vat_type['index'] ?? '';
            if ((float) $tax_id === (float) $index) {
                return $vat_type;
            }
        }
        return ['index' => 0, 'rate' => 0, 'name' => '0%'];
    }
    private function calculate_tax_rate_from_amount(OrderItem $order_item): array
    {
        if ($order_item->get_vat_price() !== 0.0 && $order_item->get_rate() === 0.0) {
            $rate = $order_item->get_vat_price() / $order_item->get_net_price() * 100;
            return ['index' => 0, 'rate' => $rate, 'name' => $rate . '%'];
        }
        return ['index' => 0, 'rate' => 0, 'name' => '0%'];
    }
    /**
     * @param int $id
     *
     * @return array
     */
    private function get_product_attributes(int $id): array
    {
        $parsed_attributes = [];
        $product = wc_get_product($id);
        if ($product) {
            $attributes = $product->get_attributes();
            foreach ($attributes as $attribute_key => $attribute) {
                if ($attribute instanceof WC_Product_Attribute) {
                    $parsed_attributes[$attribute_key] = ['key' => $attribute_key, 'id' => $attribute->get_id(), 'values' => $attribute->get_options(), 'name' => $attribute->get_name(), 'visible' => $attribute->get_visible()];
                }
            }
        }
        return $parsed_attributes;
    }
    /**
     * @param array $meta_data
     *
     * @return string
     */
    private function get_variation_info(array $meta_data): string
    {
        $variation_data = [];
        foreach ($meta_data as $meta) {
            $variation_data[] = $meta->key . ': ' . $meta->value;
        }
        if (!empty($variation_data)) {
            return ' (' . implode(', ', $variation_data) . ')';
        }
        return '';
    }
    /**
     * @param OrderItem $order_item
     *
     * @return string
     */
    private function get_item_type(OrderItem $order_item): string
    {
        $type = $order_item->get_type();
        $item_type = 'product';
        if ($type === 'shipping') {
            $item_type = 'shipping';
        }
        if ($type === 'fee') {
            $item_type = 'service';
        }
        if ($type === 'line_item') {
            $wc_order_item = $order_item->get_item_object();
            if (is_callable([$wc_order_item, 'get_product'])) {
                $product = $wc_order_item->get_product();
                if ($product && $product->is_virtual()) {
                    $item_type = 'service';
                }
            }
        }
        return $item_type;
    }
}
